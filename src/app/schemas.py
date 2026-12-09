from datetime import datetime
from typing import Literal

from pydantic import BaseModel, ConfigDict, Field

EMAIL_RE = r"^[^@\s]+@[^@\s]+\.[^@\s]+$"
Estado = Literal["APARTADO", "PAGADO", "EMPACADO", "ENVIADO", "ENTREGADO",
                 "EXPIRADO", "CANCELADO", "DEVUELTO"]


class Salida(BaseModel):
    model_config = ConfigDict(from_attributes=True)


class RegistroIn(BaseModel):
    nombre: str = Field(min_length=2, max_length=80)
    email: str = Field(pattern=EMAIL_RE, max_length=120)
    password: str = Field(min_length=6, max_length=72)


class UsuarioOut(Salida):
    id: int
    nombre: str
    email: str
    rol: str


class TokenOut(BaseModel):
    access_token: str
    token_type: str = "bearer"


class LibroIn(BaseModel):
    titulo: str = Field(min_length=1, max_length=200)
    autor: str = Field(min_length=1, max_length=120)
    isbn: str | None = Field(default=None, max_length=20)
    precio: float = Field(gt=0)
    stock: int = Field(ge=0)


class LibroUpdate(BaseModel):
    titulo: str | None = Field(default=None, min_length=1, max_length=200)
    autor: str | None = Field(default=None, min_length=1, max_length=120)
    isbn: str | None = Field(default=None, max_length=20)
    precio: float | None = Field(default=None, gt=0)
    stock: int | None = Field(default=None, ge=0)


class LibroOut(LibroIn, Salida):
    id: int


class ItemIn(BaseModel):
    libro_id: int
    cantidad: int = Field(ge=1, le=20)


class PedidoIn(BaseModel):
    items: list[ItemIn] = Field(min_length=1, max_length=50)


class TransicionIn(BaseModel):
    estado: Estado


class ItemOut(Salida):
    libro_id: int
    titulo: str
    cantidad: int
    precio_unit: float


class EventoOut(Salida):
    de: str | None
    a: str
    creado_en: datetime


class PedidoOut(Salida):
    id: int
    estado: str
    total: float
    creado_en: datetime
    expira_en: datetime | None
    items: list[ItemOut]


class PedidoDetalleOut(PedidoOut):
    eventos: list[EventoOut]
