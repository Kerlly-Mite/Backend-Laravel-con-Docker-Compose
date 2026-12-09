from fastapi import APIRouter, Depends, HTTPException, Query
from sqlalchemy import select
from sqlalchemy.orm import Session

from ..database import get_db
from ..deps import solo_admin, tenant_actual
from ..models import Libro, Tenant, Usuario
from ..schemas import LibroIn, LibroOut, LibroUpdate

router = APIRouter(prefix="/libros", tags=["Catálogo"])


@router.get("", response_model=list[LibroOut])
def listar(q: str | None = None, limit: int = Query(20, ge=1, le=100), offset: int = Query(0, ge=0),
           tenant: Tenant = Depends(tenant_actual), db: Session = Depends(get_db)):
    consulta = select(Libro).where(Libro.tenant_id == tenant.id)
    if q:
        consulta = consulta.where(Libro.titulo.ilike(f"%{q}%"))
    return db.scalars(consulta.order_by(Libro.titulo).limit(limit).offset(offset)).all()


@router.post("", response_model=LibroOut, status_code=201)
def crear(datos: LibroIn, tenant: Tenant = Depends(tenant_actual), _: Usuario = Depends(solo_admin),
          db: Session = Depends(get_db)):
    libro = Libro(tenant_id=tenant.id, **datos.model_dump())
    db.add(libro)
    db.commit()
    return libro


@router.patch("/{libro_id}", response_model=LibroOut)
def actualizar(libro_id: int, datos: LibroUpdate, tenant: Tenant = Depends(tenant_actual),
               _: Usuario = Depends(solo_admin), db: Session = Depends(get_db)):
    libro = db.scalar(select(Libro).where(Libro.id == libro_id, Libro.tenant_id == tenant.id))
    if not libro:
        raise HTTPException(404, "Libro no encontrado")
    for campo, valor in datos.model_dump(exclude_unset=True).items():
        setattr(libro, campo, valor)
    db.commit()
    return libro
