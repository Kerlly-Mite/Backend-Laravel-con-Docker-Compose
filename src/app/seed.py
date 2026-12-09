from sqlalchemy import select
from sqlalchemy.orm import Session

from .models import Libro, Tenant, Usuario
from .security import hash_password

LIBROS = [("Cien años de soledad", "Gabriel García Márquez", 18.50, 10),
          ("Don Quijote de la Mancha", "Miguel de Cervantes", 22.00, 5),
          ("El principito", "Antoine de Saint-Exupéry", 9.90, 25),
          ("Rayuela", "Julio Cortázar", 16.75, 8),
          ("Ficciones", "Jorge Luis Borges", 14.20, 12),
          ("Huasipungo", "Jorge Icaza", 11.00, 6)]


def sembrar(db: Session) -> None:
    """Idempotente: solo siembra si no hay tenants."""
    if db.scalar(select(Tenant.id).limit(1)):
        return
    for slug, nombre in (("cervantes", "Librería Cervantes"), ("borges", "Librería Borges")):
        tenant = Tenant(slug=slug, nombre=nombre)
        db.add(tenant)
        db.flush()
        db.add_all([
            Usuario(tenant_id=tenant.id, nombre="Administrador", email=f"admin@{slug}.test",
                    password_hash=hash_password("password"), rol="admin"),
            Usuario(tenant_id=tenant.id, nombre="Cliente Demo", email=f"cliente@{slug}.test",
                    password_hash=hash_password("password"), rol="cliente"),
        ])
        db.add_all([Libro(tenant_id=tenant.id, titulo=t, autor=a, precio=p, stock=s) for t, a, p, s in LIBROS])
    db.commit()
