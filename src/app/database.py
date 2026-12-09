from sqlalchemy import create_engine
from sqlalchemy.orm import DeclarativeBase, sessionmaker

from .config import DATABASE_URL

if DATABASE_URL.startswith("sqlite"):
    opciones = {"connect_args": {"check_same_thread": False}}
else:
    # Pool de conexiones: evita abrir una conexión nueva por petición (latencia)
    opciones = {"pool_size": 10, "max_overflow": 10, "pool_pre_ping": True}

engine = create_engine(DATABASE_URL, **opciones)
SessionLocal = sessionmaker(bind=engine, autoflush=False, expire_on_commit=False)


class Base(DeclarativeBase):
    pass


def get_db():
    db = SessionLocal()
    try:
        yield db
    finally:
        db.close()
