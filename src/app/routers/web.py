"""Pantallas del sistema (HTML renderizado en el servidor). La API JSON vive en auth/libros/pedidos."""
import re
from datetime import timedelta

from fastapi import APIRouter, Depends, Form, HTTPException, Request
from pydantic import ValidationError
from sqlalchemy import func, select
from sqlalchemy.orm import Session, selectinload

from .. import servicios
from ..config import APARTADO_HORAS, DOMINIO_BASE, TOKEN_MINUTOS
from ..database import get_db
from ..models import EventoPedido, ItemPedido, Libro, Pedido, Tenant, Usuario, ahora
from ..schemas import ItemIn
from ..security import crear_token, hash_password, verificar_password
from ..webdeps import CERRADOS, COLUMNAS, admin_web, redirigir, sesion_web, vista

router = APIRouter(include_in_schema=False)
EMAIL_RE = re.compile(r"^[^@\s]+@[^@\s]+\.[^@\s]+$")
ACTIVOS = ("APARTADO", "PAGADO", "EMPACADO", "ENVIADO")


def _cookie_sesion(resp, tenant: Tenant, usuario: Usuario):
    resp.set_cookie("token", crear_token(usuario.id, tenant.slug, usuario.rol), httponly=True,
                    samesite="lax", max_age=TOKEN_MINUTOS * 60)
    resp.set_cookie("tenant", tenant.slug, max_age=60 * 60 * 24 * 30, samesite="lax")
    return resp


def _slug_inicial(request: Request) -> str | None:
    host = request.headers.get("host", "").split(":")[0]
    if host.endswith("." + DOMINIO_BASE):
        return host[: -len(DOMINIO_BASE) - 1]
    return request.cookies.get("tenant")


def _tenants(db: Session):
    return db.scalars(select(Tenant).order_by(Tenant.nombre)).all()


def _volver(url: str, defecto: str = "/ordenes") -> str:
    return url if url.startswith("/") and not url.startswith("//") else defecto


# ───────────── Autenticación ─────────────
@router.get("/")
def raiz(request: Request):
    return redirigir("/panel" if request.cookies.get("token") else "/login")


@router.get("/login")
def login_form(request: Request, db: Session = Depends(get_db)):
    return vista(request, "auth/login.html", {"tenants": _tenants(db), "slug_sel": _slug_inicial(request), "email": ""})


@router.post("/login")
def login(request: Request, tenant: str = Form(...), email: str = Form(...), password: str = Form(...),
          db: Session = Depends(get_db)):
    t = db.scalar(select(Tenant).where(Tenant.slug == tenant))
    u = db.scalar(select(Usuario).where(Usuario.tenant_id == t.id, Usuario.email == email.strip().lower())) if t else None
    if not u or not verificar_password(password, u.password_hash):
        return vista(request, "auth/login.html", {"tenants": _tenants(db), "slug_sel": tenant, "email": email,
                                                  "error": "Correo o contraseña incorrectos."}, 401)
    return _cookie_sesion(redirigir("/panel", f"Bienvenido, {u.nombre}."), t, u)


@router.get("/registro")
def registro_form(request: Request, db: Session = Depends(get_db)):
    return vista(request, "auth/registro.html", {"tenants": _tenants(db), "slug_sel": _slug_inicial(request),
                                                 "datos": {}, "errores": {}})


@router.post("/registro")
def registro(request: Request, tenant: str = Form(...), nombre: str = Form(""), email: str = Form(""),
             password: str = Form(""), confirmar: str = Form(""), db: Session = Depends(get_db)):
    t = db.scalar(select(Tenant).where(Tenant.slug == tenant))
    email = email.strip().lower()
    errores = {}
    if not t:
        errores["tenant"] = "Elige una librería."
    if len(nombre.strip()) < 2:
        errores["nombre"] = "Escribe tu nombre (mínimo 2 letras)."
    if not EMAIL_RE.match(email):
        errores["email"] = "Correo electrónico no válido."
    elif t and db.scalar(select(Usuario.id).where(Usuario.tenant_id == t.id, Usuario.email == email)):
        errores["email"] = "Ese correo ya está registrado en esta librería."
    if len(password) < 6:
        errores["password"] = "La contraseña debe tener al menos 6 caracteres."
    elif password != confirmar:
        errores["confirmar"] = "Las contraseñas no coinciden."
    if errores:
        return vista(request, "auth/registro.html", {"tenants": _tenants(db), "slug_sel": tenant,
                                                     "datos": {"nombre": nombre, "email": email}, "errores": errores}, 422)
    u = Usuario(tenant_id=t.id, nombre=nombre.strip(), email=email, password_hash=hash_password(password), rol="cliente")
    db.add(u)
    db.commit()
    return _cookie_sesion(redirigir("/panel", "Cuenta creada. ¡Bienvenido!"), t, u)


@router.post("/logout")
def logout():
    resp = redirigir("/login", "Sesión cerrada.")
    resp.delete_cookie("token")
    return resp


# ───────────── Panel ─────────────
@router.get("/panel")
def panel(request: Request, ses=Depends(sesion_web), db: Session = Depends(get_db)):
    t, u = ses
    base = select(Pedido).where(Pedido.tenant_id == t.id)
    if u.rol != "admin":
        base = base.where(Pedido.usuario_id == u.id)
    filas = db.execute(select(Pedido.estado, func.count(), func.coalesce(func.sum(Pedido.total), 0))
                       .where(Pedido.id.in_(base.with_only_columns(Pedido.id))).group_by(Pedido.estado)).all()
    por_estado = {e: {"n": n, "total": float(s)} for e, n, s in filas}
    recientes = db.scalars(base.options(selectinload(Pedido.cliente)).order_by(Pedido.id.desc()).limit(8)).all()
    ctx = {"tenant": t, "usuario": u, "seccion": "panel", "por_estado": por_estado, "recientes": recientes,
           "activos": sum(por_estado.get(e, {"n": 0})["n"] for e in ACTIVOS),
           "ingresos": sum(por_estado.get(e, {"total": 0})["total"] for e in ("PAGADO", "EMPACADO", "ENVIADO", "ENTREGADO"))}
    if u.rol == "admin":
        ctx["por_vencer"] = db.scalar(select(func.count()).select_from(Pedido).where(
            Pedido.tenant_id == t.id, Pedido.estado == "APARTADO", Pedido.expira_en <= ahora() + timedelta(hours=24)))
        ctx["stock_bajo"] = db.scalars(select(Libro).where(Libro.tenant_id == t.id, Libro.stock <= 3)
                                       .order_by(Libro.stock, Libro.titulo).limit(6)).all()
    return vista(request, "dashboard.html", ctx)


# ───────────── Catálogo ─────────────
def _validar_libro(titulo: str, autor: str, isbn: str, precio: str, stock: str):
    errores, datos = {}, {"titulo": titulo.strip(), "autor": autor.strip(), "isbn": isbn.strip(), "precio": precio, "stock": stock}
    if not datos["titulo"]:
        errores["titulo"] = "El título es obligatorio."
    if not datos["autor"]:
        errores["autor"] = "El autor es obligatorio."
    try:
        datos["precio_v"] = round(float(precio.replace(",", ".")), 2)
        if datos["precio_v"] <= 0:
            raise ValueError
    except ValueError:
        errores["precio"] = "Ingresa un precio mayor a 0."
    try:
        datos["stock_v"] = int(stock)
        if datos["stock_v"] < 0:
            raise ValueError
    except ValueError:
        errores["stock"] = "El stock debe ser un número entero (0 o más)."
    return errores, datos


def _vista_catalogo(request, ses, db, q="", errores=None, datos=None, estado=200):
    t, u = ses
    consulta = select(Libro).where(Libro.tenant_id == t.id)
    if q:
        consulta = consulta.where(Libro.titulo.ilike(f"%{q}%"))
    libros = db.scalars(consulta.order_by(Libro.titulo).limit(200)).all()
    return vista(request, "libros/index.html", {"tenant": t, "usuario": u, "seccion": "catalogo", "libros": libros,
                                                "q": q, "errores": errores or {}, "datos": datos or {}}, estado)


@router.get("/catalogo")
def catalogo(request: Request, q: str = "", ses=Depends(sesion_web), db: Session = Depends(get_db)):
    return _vista_catalogo(request, ses, db, q.strip())


@router.post("/catalogo")
def catalogo_crear(request: Request, titulo: str = Form(""), autor: str = Form(""), isbn: str = Form(""),
                   precio: str = Form(""), stock: str = Form(""), ses=Depends(admin_web), db: Session = Depends(get_db)):
    errores, datos = _validar_libro(titulo, autor, isbn, precio, stock)
    if errores:
        return _vista_catalogo(request, ses, db, errores=errores, datos=datos, estado=422)
    db.add(Libro(tenant_id=ses[0].id, titulo=datos["titulo"], autor=datos["autor"], isbn=datos["isbn"] or None,
                 precio=datos["precio_v"], stock=datos["stock_v"]))
    db.commit()
    return redirigir("/catalogo", "Libro agregado al catálogo.")


def _libro_o_none(db, tenant_id, libro_id):
    return db.scalar(select(Libro).where(Libro.id == libro_id, Libro.tenant_id == tenant_id))


@router.get("/catalogo/{libro_id}/editar")
def libro_editar(libro_id: int, request: Request, ses=Depends(admin_web), db: Session = Depends(get_db)):
    libro = _libro_o_none(db, ses[0].id, libro_id)
    if not libro:
        return redirigir("/catalogo", "Libro no encontrado.", "error")
    datos = {"titulo": libro.titulo, "autor": libro.autor, "isbn": libro.isbn or "", "precio": f"{libro.precio:.2f}", "stock": str(libro.stock)}
    return vista(request, "libros/editar.html", {"tenant": ses[0], "usuario": ses[1], "seccion": "catalogo",
                                                 "libro": libro, "datos": datos, "errores": {}})


@router.post("/catalogo/{libro_id}/editar")
def libro_actualizar(libro_id: int, request: Request, titulo: str = Form(""), autor: str = Form(""), isbn: str = Form(""),
                     precio: str = Form(""), stock: str = Form(""), ses=Depends(admin_web), db: Session = Depends(get_db)):
    libro = _libro_o_none(db, ses[0].id, libro_id)
    if not libro:
        return redirigir("/catalogo", "Libro no encontrado.", "error")
    errores, datos = _validar_libro(titulo, autor, isbn, precio, stock)
    if errores:
        return vista(request, "libros/editar.html", {"tenant": ses[0], "usuario": ses[1], "seccion": "catalogo",
                                                     "libro": libro, "datos": datos, "errores": errores}, 422)
    libro.titulo, libro.autor, libro.isbn = datos["titulo"], datos["autor"], datos["isbn"] or None
    libro.precio, libro.stock = datos["precio_v"], datos["stock_v"]
    db.commit()
    return redirigir("/catalogo", "Libro actualizado.")


@router.post("/catalogo/{libro_id}/apartar")
def apartar(libro_id: int, cantidad: int = Form(1), ses=Depends(sesion_web), db: Session = Depends(get_db)):
    t, u = ses
    if u.rol == "admin":
        return redirigir("/catalogo", "El administrador no aparta libros: entra con una cuenta de cliente.", "error")
    try:
        pedido = servicios.crear_pedido(db, t, u, [ItemIn(libro_id=libro_id, cantidad=cantidad)])
    except ValidationError:
        return redirigir("/catalogo", "La cantidad debe estar entre 1 y 20.", "error")
    except HTTPException as e:
        db.rollback()
        return redirigir("/catalogo", e.detail, "error")
    return redirigir(f"/ordenes/{pedido.id}", f"Apartado listo: tienes {APARTADO_HORAS:g} h para pagarlo.")


# ───────────── Pedidos ─────────────
@router.get("/ordenes")
def ordenes(request: Request, ses=Depends(sesion_web), db: Session = Depends(get_db)):
    t, u = ses
    q = (select(Pedido).where(Pedido.tenant_id == t.id)
         .options(selectinload(Pedido.items).selectinload(ItemPedido.libro), selectinload(Pedido.cliente))
         .order_by(Pedido.id.desc()).limit(300))
    if u.rol != "admin":
        q = q.where(Pedido.usuario_id == u.id)
    pedidos = db.scalars(q).all()
    grupos = {c: [p for p in pedidos if p.estado == c] for c in COLUMNAS}
    cerrados = [p for p in pedidos if p.estado in CERRADOS]
    return vista(request, "pedidos/index.html", {"tenant": t, "usuario": u, "seccion": "ordenes", "pedidos": pedidos,
                                                 "grupos": grupos, "cerrados": cerrados})


@router.get("/ordenes/{pedido_id}")
def orden_detalle(pedido_id: int, request: Request, ses=Depends(sesion_web), db: Session = Depends(get_db)):
    t, u = ses
    try:
        pedido = servicios.obtener_pedido(db, t, u, pedido_id)
    except HTTPException:
        return redirigir("/ordenes", "Pedido no encontrado.", "error")
    return vista(request, "pedidos/show.html", {"tenant": t, "usuario": u, "seccion": "ordenes", "p": pedido,
                                                "cliente": db.get(Usuario, pedido.usuario_id)})


@router.post("/ordenes/{pedido_id}/estado")
def orden_estado(pedido_id: int, estado: str = Form(...), volver: str = Form("/ordenes"),
                 ses=Depends(sesion_web), db: Session = Depends(get_db)):
    t, u = ses
    try:
        servicios.cambiar_estado(db, t, u, pedido_id, estado)
    except HTTPException as e:
        db.rollback()
        return redirigir(_volver(volver), e.detail, "error")
    return redirigir(_volver(volver), f"Pedido PED-{pedido_id:06d} ahora está {estado}.")


@router.post("/ordenes/expirar")
def orden_expirar(ses=Depends(admin_web), db: Session = Depends(get_db)):
    n = servicios.expirar_vencidos(db)
    return redirigir("/ordenes", f"{n} apartado(s) vencido(s) liberado(s)." if n else "No hay apartados vencidos.")
