from fastapi import APIRouter, Depends
from sqlalchemy import func, select
from sqlalchemy.orm import Session

from .. import servicios
from ..database import get_db
from ..deps import solo_admin, tenant_actual, usuario_actual
from ..models import Pedido, Tenant, Usuario
from ..schemas import Estado, PedidoDetalleOut, PedidoIn, PedidoOut, TransicionIn

router = APIRouter(prefix="/pedidos", tags=["Pedidos y apartados"])


@router.post("", response_model=PedidoOut, status_code=201)
def crear(datos: PedidoIn, tenant: Tenant = Depends(tenant_actual),
          usuario: Usuario = Depends(usuario_actual), db: Session = Depends(get_db)):
    """Aparta los libros (reserva el stock por APARTADO_HORAS horas)."""
    return servicios.crear_pedido(db, tenant, usuario, datos.items)


@router.get("", response_model=list[PedidoOut])
def listar(estado: Estado | None = None, limit: int = 50, offset: int = 0,
           tenant: Tenant = Depends(tenant_actual), usuario: Usuario = Depends(usuario_actual),
           db: Session = Depends(get_db)):
    q = (select(Pedido).where(Pedido.tenant_id == tenant.id).options(*servicios.opciones_pedido()[:1])
         .order_by(Pedido.id.desc()).limit(min(limit, 100)).offset(offset))
    if usuario.rol != "admin":
        q = q.where(Pedido.usuario_id == usuario.id)
    if estado:
        q = q.where(Pedido.estado == estado)
    return db.scalars(q).all()


@router.get("/resumen")
def resumen(tenant: Tenant = Depends(tenant_actual), _: Usuario = Depends(solo_admin),
            db: Session = Depends(get_db)):
    """Tablero del administrador: pedidos e importe por estado."""
    filas = db.execute(select(Pedido.estado, func.count(), func.coalesce(func.sum(Pedido.total), 0))
                       .where(Pedido.tenant_id == tenant.id).group_by(Pedido.estado)).all()
    return {estado: {"pedidos": n, "importe": round(float(total), 2)} for estado, n, total in filas}


@router.post("/expirar")
def expirar(_: Usuario = Depends(solo_admin), db: Session = Depends(get_db)):
    """Fuerza la expiración de apartados vencidos (también corre sola cada minuto)."""
    return {"expirados": servicios.expirar_vencidos(db)}


@router.get("/{pedido_id}", response_model=PedidoDetalleOut)
def detalle(pedido_id: int, tenant: Tenant = Depends(tenant_actual),
            usuario: Usuario = Depends(usuario_actual), db: Session = Depends(get_db)):
    return servicios.obtener_pedido(db, tenant, usuario, pedido_id)


@router.post("/{pedido_id}/transicion", response_model=PedidoDetalleOut)
def transicion(pedido_id: int, datos: TransicionIn, tenant: Tenant = Depends(tenant_actual),
               usuario: Usuario = Depends(usuario_actual), db: Session = Depends(get_db)):
    """APARTADO→PAGADO→EMPACADO→ENVIADO→ENTREGADO (+ CANCELADO / DEVUELTO)."""
    return servicios.cambiar_estado(db, tenant, usuario, pedido_id, datos.estado)
