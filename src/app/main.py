import asyncio
import time
from contextlib import asynccontextmanager

from fastapi import FastAPI
from fastapi.middleware.gzip import GZipMiddleware
from fastapi.staticfiles import StaticFiles
from sqlalchemy import text

from .config import EXPIRAR_CADA_SEG
from .database import SessionLocal
from .routers import auth, libros, pedidos, web
from .servicios import expirar_vencidos
from .webdeps import BASE, Redirigir, redirigir


def _expirar() -> None:
    with SessionLocal() as db:
        expirar_vencidos(db)


async def _bucle_expiracion() -> None:
    while True:
        await asyncio.sleep(EXPIRAR_CADA_SEG)
        try:
            await asyncio.to_thread(_expirar)  # no bloquea el event loop
        except Exception as e:  # la tarea nunca debe morir
            print("Error al expirar apartados:", e)


@asynccontextmanager
async def lifespan(app: FastAPI):
    tarea = asyncio.create_task(_bucle_expiracion())
    yield
    tarea.cancel()


app = FastAPI(title="LibroFlow", version="1.0.0", lifespan=lifespan,
              description="Backend SaaS multitenant para librerías: catálogo, pedidos y apartados con flujo de estados.")
app.add_middleware(GZipMiddleware, minimum_size=500)


@app.middleware("http")
async def medir_tiempo(request, call_next):
    """Cabecera X-Process-Time-ms para medir la latencia de cada petición."""
    t0 = time.perf_counter()
    respuesta = await call_next(request)
    respuesta.headers["X-Process-Time-ms"] = f"{(time.perf_counter() - t0) * 1000:.1f}"
    return respuesta


@app.get("/salud", tags=["Sistema"])
def salud():
    with SessionLocal() as db:
        db.execute(text("select 1"))
    return {"estado": "ok"}


@app.exception_handler(Redirigir)
async def _redirigir(request, exc: Redirigir):
    """Las pantallas protegidas redirigen al login (o al panel) con un mensaje."""
    resp = redirigir(exc.url, exc.mensaje, exc.tipo)
    if exc.cerrar_sesion:
        resp.delete_cookie("token")
    return resp


app.mount("/static", StaticFiles(directory=str(BASE / "static")), name="static")
app.include_router(web.router)
app.include_router(auth.router)
app.include_router(libros.router)
app.include_router(pedidos.router)
