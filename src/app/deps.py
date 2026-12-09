import jwt
from fastapi import Depends, HTTPException, Request
from fastapi.security import OAuth2PasswordBearer
from sqlalchemy import select
from sqlalchemy.orm import Session

from .config import DOMINIO_BASE
from .database import get_db
from .models import Tenant, Usuario
from .security import leer_token

oauth2 = OAuth2PasswordBearer(tokenUrl="auth/login")


def tenant_actual(request: Request, db: Session = Depends(get_db)) -> Tenant:
    """Resuelve el tenant por subdominio ({slug}.localhost) o por header X-Tenant."""
    host = request.headers.get("host", "").split(":")[0]
    slug = host[: -len(DOMINIO_BASE) - 1] if host.endswith("." + DOMINIO_BASE) else None
    slug = slug or request.headers.get("x-tenant")
    if not slug:
        raise HTTPException(400, "Falta el tenant: usa {slug}.localhost o el header X-Tenant")
    tenant = db.scalar(select(Tenant).where(Tenant.slug == slug))
    if not tenant:
        raise HTTPException(404, "Tenant no existe")
    return tenant


def usuario_actual(token: str = Depends(oauth2), tenant: Tenant = Depends(tenant_actual),
                   db: Session = Depends(get_db)) -> Usuario:
    try:
        datos = leer_token(token)
    except jwt.PyJWTError:
        raise HTTPException(401, "Token inválido o expirado")
    if datos.get("tenant") != tenant.slug:
        raise HTTPException(403, "El token pertenece a otra librería")
    usuario = db.get(Usuario, int(datos["sub"]))
    if not usuario or usuario.tenant_id != tenant.id:
        raise HTTPException(401, "Usuario no válido")
    return usuario


def solo_admin(usuario: Usuario = Depends(usuario_actual)) -> Usuario:
    if usuario.rol != "admin":
        raise HTTPException(403, "Solo el administrador de la librería")
    return usuario
