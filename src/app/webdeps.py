"""Piezas compartidas de la parte web: sesión por cookie, plantillas y mensajes flash."""
from datetime import timedelta, timezone
from pathlib import Path
from urllib.parse import quote, unquote
from zoneinfo import ZoneInfo

import jwt
from fastapi import Depends, Request
from fastapi.responses import RedirectResponse
from fastapi.templating import Jinja2Templates
from sqlalchemy.orm import Session

from . import workflow
from .database import get_db
from .models import Tenant, Usuario
from .security import leer_token

BASE = Path(__file__).resolve().parent
plantillas = Jinja2Templates(directory=str(BASE / "templates"))

try:
    ZONA = ZoneInfo("America/Guayaquil")
except Exception:  # sin base de zonas horarias en el sistema
    ZONA = timezone(timedelta(hours=-5))

COLUMNAS = ("APARTADO", "PAGADO", "EMPACADO", "ENVIADO", "ENTREGADO")
CERRADOS = ("CANCELADO", "EXPIRADO", "DEVUELTO")
SIGUIENTE = {  # siguiente paso del administrador en el tablero
    "APARTADO": ("PAGADO", "Registrar pago"), "PAGADO": ("EMPACADO", "Empacar"),
    "EMPACADO": ("ENVIADO", "Marcar enviado"), "ENVIADO": ("ENTREGADO", "Marcar entregado"),
    "ENTREGADO": ("DEVUELTO", "Registrar devolución"),
}


def _fecha(valor) -> str:
    if not valor:
        return "—"
    return valor.replace(tzinfo=timezone.utc).astimezone(ZONA).strftime("%d/%m/%Y %H:%M")


plantillas.env.filters["dinero"] = lambda n: f"${float(n or 0):,.2f}"
plantillas.env.filters["fecha"] = _fecha
plantillas.env.globals.update(COLUMNAS=COLUMNAS, CERRADOS=CERRADOS, SIGUIENTE=SIGUIENTE, ESTADOS=workflow.ESTADOS)


class Redirigir(Exception):
    """Se lanza desde una dependencia para redirigir (con mensaje flash opcional)."""

    def __init__(self, url: str, mensaje: str | None = None, tipo: str = "error", cerrar_sesion: bool = False):
        self.url, self.mensaje, self.tipo, self.cerrar_sesion = url, mensaje, tipo, cerrar_sesion


def redirigir(url: str, mensaje: str | None = None, tipo: str = "ok") -> RedirectResponse:
    resp = RedirectResponse(url, status_code=303)
    if mensaje:
        resp.set_cookie("flash", quote(f"{tipo}|{mensaje}"), max_age=30, httponly=True, samesite="lax")
    return resp


def vista(request, nombre: str, contexto: dict | None = None, estado: int = 200):
    flash = request.cookies.get("flash")
    tipo, mensaje = (None, None)
    if flash:
        tipo, _, mensaje = unquote(flash).partition("|")
    ctx = {"flash_tipo": tipo, "flash_msg": mensaje, **(contexto or {})}
    resp = plantillas.TemplateResponse(request, nombre, ctx, status_code=estado)
    if flash:
        resp.delete_cookie("flash")
    return resp


def sesion_web(request: Request, db: Session = Depends(get_db)) -> tuple[Tenant, Usuario]:
    token = request.cookies.get("token")
    if not token:
        raise Redirigir("/login")
    try:
        datos = leer_token(token)
    except jwt.PyJWTError:
        raise Redirigir("/login", "Tu sesión expiró. Ingresa de nuevo.", cerrar_sesion=True)
    usuario = db.get(Usuario, int(datos["sub"]))
    tenant = db.get(Tenant, usuario.tenant_id) if usuario else None
    if not usuario or not tenant or tenant.slug != datos.get("tenant"):
        raise Redirigir("/login", cerrar_sesion=True)
    return tenant, usuario


def admin_web(ses: tuple[Tenant, Usuario] = Depends(sesion_web)) -> tuple[Tenant, Usuario]:
    if ses[1].rol != "admin":
        raise Redirigir("/panel", "Esa sección es solo para el administrador de la librería.")
    return ses
