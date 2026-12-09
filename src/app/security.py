import hashlib
import hmac
import os
from datetime import datetime, timedelta, timezone

import jwt

from .config import SECRET_KEY, TOKEN_MINUTOS

ITERACIONES = 100_000


def hash_password(password: str) -> str:
    sal = os.urandom(16)
    h = hashlib.pbkdf2_hmac("sha256", password.encode(), sal, ITERACIONES)
    return f"{sal.hex()}${h.hex()}"


def verificar_password(password: str, guardado: str) -> bool:
    sal, h = guardado.split("$")
    calc = hashlib.pbkdf2_hmac("sha256", password.encode(), bytes.fromhex(sal), ITERACIONES)
    return hmac.compare_digest(calc.hex(), h)


def crear_token(usuario_id: int, tenant_slug: str, rol: str) -> str:
    exp = datetime.now(timezone.utc) + timedelta(minutes=TOKEN_MINUTOS)
    return jwt.encode({"sub": str(usuario_id), "tenant": tenant_slug, "rol": rol, "exp": exp},
                      SECRET_KEY, algorithm="HS256")


def leer_token(token: str) -> dict:
    return jwt.decode(token, SECRET_KEY, algorithms=["HS256"])
