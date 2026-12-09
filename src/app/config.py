import os

DATABASE_URL = os.getenv("DATABASE_URL", "sqlite:///./libroflow.db")
SECRET_KEY = os.getenv("SECRET_KEY", "cambia-esto-en-produccion")
TOKEN_MINUTOS = int(os.getenv("TOKEN_MINUTOS", "120"))
APARTADO_HORAS = int(os.getenv("APARTADO_HORAS", "48"))
EXPIRAR_CADA_SEG = int(os.getenv("EXPIRAR_CADA_SEG", "60"))
DOMINIO_BASE = os.getenv("DOMINIO_BASE", "localhost")
