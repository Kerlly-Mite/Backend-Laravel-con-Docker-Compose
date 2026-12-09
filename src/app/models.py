from datetime import datetime, timezone
from typing import Optional

from sqlalchemy import DateTime, ForeignKey, Index, Integer, Numeric, String, UniqueConstraint
from sqlalchemy.orm import Mapped, mapped_column, relationship

from .database import Base


def ahora() -> datetime:
    """UTC sin zona horaria (compatible con PostgreSQL y SQLite)."""
    return datetime.now(timezone.utc).replace(tzinfo=None)


def dinero():
    return Numeric(10, 2, asdecimal=False)


class Tenant(Base):
    """Una librería = un tenant. Todos los datos llevan tenant_id."""
    __tablename__ = "tenants"
    id: Mapped[int] = mapped_column(primary_key=True)
    slug: Mapped[str] = mapped_column(String(50), unique=True)
    nombre: Mapped[str] = mapped_column(String(120))


class Usuario(Base):
    __tablename__ = "usuarios"
    __table_args__ = (UniqueConstraint("tenant_id", "email"),)
    id: Mapped[int] = mapped_column(primary_key=True)
    tenant_id: Mapped[int] = mapped_column(ForeignKey("tenants.id"), index=True)
    nombre: Mapped[str] = mapped_column(String(80))
    email: Mapped[str] = mapped_column(String(120))
    password_hash: Mapped[str] = mapped_column(String(200))
    rol: Mapped[str] = mapped_column(String(10), default="cliente")  # admin | cliente


class Libro(Base):
    __tablename__ = "libros"
    __table_args__ = (Index("ix_libros_tenant_titulo", "tenant_id", "titulo"),)
    id: Mapped[int] = mapped_column(primary_key=True)
    tenant_id: Mapped[int] = mapped_column(ForeignKey("tenants.id"))
    titulo: Mapped[str] = mapped_column(String(200))
    autor: Mapped[str] = mapped_column(String(120))
    isbn: Mapped[str | None] = mapped_column(String(20), nullable=True)
    precio: Mapped[float] = mapped_column(dinero())
    stock: Mapped[int] = mapped_column(Integer, default=0)


class Pedido(Base):
    __tablename__ = "pedidos"
    __table_args__ = (Index("ix_pedidos_tenant_estado", "tenant_id", "estado"),
                      Index("ix_pedidos_estado_expira", "estado", "expira_en"))
    id: Mapped[int] = mapped_column(primary_key=True)
    tenant_id: Mapped[int] = mapped_column(ForeignKey("tenants.id"))
    usuario_id: Mapped[int] = mapped_column(ForeignKey("usuarios.id"), index=True)
    estado: Mapped[str] = mapped_column(String(12), default="APARTADO")
    total: Mapped[float] = mapped_column(dinero(), default=0)
    creado_en: Mapped[datetime] = mapped_column(DateTime, default=ahora)
    expira_en: Mapped[datetime | None] = mapped_column(DateTime, nullable=True)
    cliente: Mapped["Usuario"] = relationship()
    items: Mapped[list["ItemPedido"]] = relationship(back_populates="pedido", cascade="all, delete-orphan")
    eventos: Mapped[list["EventoPedido"]] = relationship(order_by="EventoPedido.id", cascade="all, delete-orphan")


class ItemPedido(Base):
    __tablename__ = "items_pedido"
    id: Mapped[int] = mapped_column(primary_key=True)
    pedido_id: Mapped[int] = mapped_column(ForeignKey("pedidos.id"), index=True)
    libro_id: Mapped[int] = mapped_column(ForeignKey("libros.id"))
    cantidad: Mapped[int] = mapped_column(Integer)
    precio_unit: Mapped[float] = mapped_column(dinero())
    pedido: Mapped[Pedido] = relationship(back_populates="items")
    libro: Mapped[Libro] = relationship()

    @property
    def titulo(self) -> str:
        return self.libro.titulo


class EventoPedido(Base):
    """Historial de auditoría: quién movió el pedido y cuándo."""
    __tablename__ = "eventos_pedido"
    id: Mapped[int] = mapped_column(primary_key=True)
    pedido_id: Mapped[int] = mapped_column(ForeignKey("pedidos.id"), index=True)
    de: Mapped[str | None] = mapped_column(String(12), nullable=True)
    a: Mapped[str] = mapped_column(String(12))
    usuario_id: Mapped[int | None] = mapped_column(ForeignKey("usuarios.id"), nullable=True)
    creado_en: Mapped[datetime] = mapped_column(DateTime, default=ahora)
    usuario: Mapped[Optional["Usuario"]] = relationship()
