from fastapi import APIRouter, Depends, HTTPException
from fastapi.security import OAuth2PasswordRequestForm
from sqlalchemy import select
from sqlalchemy.orm import Session

from ..database import get_db
from ..deps import tenant_actual, usuario_actual
from ..models import Tenant, Usuario
from ..schemas import RegistroIn, TokenOut, UsuarioOut
from ..security import crear_token, hash_password, verificar_password

router = APIRouter(prefix="/auth", tags=["Autenticación"])


@router.post("/registro", response_model=UsuarioOut, status_code=201)
def registro(datos: RegistroIn, tenant: Tenant = Depends(tenant_actual), db: Session = Depends(get_db)):
    if db.scalar(select(Usuario).where(Usuario.tenant_id == tenant.id, Usuario.email == datos.email)):
        raise HTTPException(409, "Ese correo ya está registrado en esta librería")
    usuario = Usuario(tenant_id=tenant.id, nombre=datos.nombre, email=datos.email,
                      password_hash=hash_password(datos.password), rol="cliente")
    db.add(usuario)
    db.commit()
    return usuario


@router.post("/login", response_model=TokenOut)
def login(form: OAuth2PasswordRequestForm = Depends(), tenant: Tenant = Depends(tenant_actual),
          db: Session = Depends(get_db)):
    usuario = db.scalar(select(Usuario).where(Usuario.tenant_id == tenant.id, Usuario.email == form.username))
    if not usuario or not verificar_password(form.password, usuario.password_hash):
        raise HTTPException(401, "Correo o contraseña incorrectos")
    return TokenOut(access_token=crear_token(usuario.id, tenant.slug, usuario.rol))


@router.get("/yo", response_model=UsuarioOut)
def yo(usuario: Usuario = Depends(usuario_actual)):
    return usuario
