"""Reglas de negocio de pedidos. Toda la lógica transaccional vive aquí."""
from datetime import timedelta

from fastapi import HTTPException
from sqlalchemy import select
from sqlalchemy.orm import Session, selectinload

from . import workflow
from .config import APARTADO_HORAS
from .models import EventoPedido, ItemPedido, Libro, Pedido, Tenant, Usuario, ahora


def _bloquear_libros(db: Session, ids: list[int], tenant_id: int | None = None) -> dict[int, Libro]:
    """SELECT ... FOR UPDATE ordenado por id: evita sobreventa y deadlocks."""
    q = select(Libro).where(Libro.id.in_(ids))
    if tenant_id is not None:
        q = q.where(Libro.tenant_id == tenant_id)
    return {l.id: l for l in db.scalars(q.order_by(Libro.id).with_for_update())}


def _devolver_stock(db: Session, pedido: Pedido) -> None:
    libros = _bloquear_libros(db, [i.libro_id for i in pedido.items])
    for item in pedido.items:
        libros[item.libro_id].stock += item.cantidad


def crear_pedido(db: Session, tenant: Tenant, usuario: Usuario, items) -> Pedido:
    cantidades: dict[int, int] = {}
    for it in items:
        cantidades[it.libro_id] = cantidades.get(it.libro_id, 0) + it.cantidad
    libros = _bloquear_libros(db, list(cantidades), tenant.id)
    faltan = set(cantidades) - set(libros)
    if faltan:
        raise HTTPException(404, f"Libros inexistentes: {sorted(faltan)}")

    pedido = Pedido(tenant_id=tenant.id, usuario_id=usuario.id, estado="APARTADO",
                    expira_en=ahora() + timedelta(hours=APARTADO_HORAS))
    total = 0.0
    for libro_id, n in cantidades.items():
        libro = libros[libro_id]
        if libro.stock < n:
            raise HTTPException(409, f"Stock insuficiente de «{libro.titulo}» (quedan {libro.stock})")
        libro.stock -= n  # el apartado reserva el stock
        total += libro.precio * n
        pedido.items.append(ItemPedido(libro_id=libro_id, libro=libro, cantidad=n, precio_unit=libro.precio))
    pedido.total = round(total, 2)
    pedido.eventos.append(EventoPedido(de=None, a="APARTADO", usuario_id=usuario.id))
    db.add(pedido)
    db.commit()
    return pedido


def opciones_pedido():
    return (selectinload(Pedido.items).selectinload(ItemPedido.libro), selectinload(Pedido.eventos))


def obtener_pedido(db: Session, tenant: Tenant, usuario: Usuario, pedido_id: int, bloquear=False) -> Pedido:
    q = select(Pedido).where(Pedido.id == pedido_id, Pedido.tenant_id == tenant.id).options(*opciones_pedido())
    if usuario.rol != "admin":
        q = q.where(Pedido.usuario_id == usuario.id)
    if bloquear:
        q = q.with_for_update(of=Pedido)
    pedido = db.scalar(q)
    if not pedido:
        raise HTTPException(404, "Pedido no encontrado")
    return pedido


def cambiar_estado(db: Session, tenant: Tenant, usuario: Usuario, pedido_id: int, nuevo: str) -> Pedido:
    pedido = obtener_pedido(db, tenant, usuario, pedido_id, bloquear=True)
    if usuario.rol != "admin" and nuevo not in workflow.CLIENTE_PUEDE:
        raise HTTPException(403, "Esa transición solo la puede hacer el administrador")
    try:
        workflow.validar(pedido.estado, nuevo)
    except workflow.TransicionInvalida as e:
        raise HTTPException(409, str(e))
    if nuevo == "PAGADO" and pedido.expira_en and pedido.expira_en <= ahora():
        raise HTTPException(409, "El apartado ya venció; haz un pedido nuevo")
    if nuevo in workflow.LIBERAN_STOCK:
        _devolver_stock(db, pedido)
    pedido.eventos.append(EventoPedido(de=pedido.estado, a=nuevo, usuario_id=usuario.id))
    pedido.estado = nuevo
    pedido.expira_en = None
    db.commit()
    return pedido


def expirar_vencidos(db: Session) -> int:
    """Libera el stock de apartados vencidos. skip_locked permite varios workers a la vez."""
    vencidos = db.scalars(select(Pedido).where(Pedido.estado == "APARTADO", Pedido.expira_en <= ahora())
                          .options(selectinload(Pedido.items)).with_for_update(skip_locked=True)).all()
    for pedido in vencidos:
        _devolver_stock(db, pedido)
        pedido.eventos.append(EventoPedido(de="APARTADO", a="EXPIRADO", usuario_id=None))
        pedido.estado = "EXPIRADO"
        pedido.expira_en = None
    db.commit()
    return len(vencidos)
