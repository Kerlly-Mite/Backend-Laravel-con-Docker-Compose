"""Espera a PostgreSQL, crea las tablas y siembra datos. Se ejecuta ANTES de arrancar los workers."""
import time

from sqlalchemy import text

from . import models  # noqa: F401  (registra las tablas)
from .database import Base, SessionLocal, engine
from .seed import sembrar


def esperar_db(intentos: int = 30) -> None:
    for _ in range(intentos):
        try:
            with engine.connect() as conn:
                conn.execute(text("select 1"))
            return
        except Exception:
            time.sleep(1)
    raise RuntimeError("No hay conexión con la base de datos")


def main() -> None:
    esperar_db()
    Base.metadata.create_all(engine)
    with SessionLocal() as db:
        sembrar(db)
    print("Base de datos lista")


if __name__ == "__main__":
    main()
