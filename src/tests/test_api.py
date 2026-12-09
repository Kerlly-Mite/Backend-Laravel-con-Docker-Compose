from sqlalchemy import update

from app.database import SessionLocal
from app.models import Pedido, ahora
from datetime import timedelta
from tests.conftest import cabeceras


def primer_libro(client, h):
    return client.get("/libros", headers=h).json()[0]


def apartar(client, h, libro_id, cantidad=1):
    return client.post("/pedidos", json={"items": [{"libro_id": libro_id, "cantidad": cantidad}]}, headers=h)


def test_flujo_completo_y_stock(client):
    cli = cabeceras(client, "cervantes", "cliente@cervantes.test")
    adm = cabeceras(client, "cervantes", "admin@cervantes.test")
    libro = primer_libro(client, cli)
    r = apartar(client, cli, libro["id"], 2)
    assert r.status_code == 201 and r.json()["estado"] == "APARTADO"
    pid = r.json()["id"]
    assert client.get("/libros", headers=cli).json()[0]["stock"] == libro["stock"] - 2
    assert client.post(f"/pedidos/{pid}/transicion", json={"estado": "PAGADO"}, headers=cli).status_code == 200
    for estado in ("EMPACADO", "ENVIADO", "ENTREGADO"):
        r = client.post(f"/pedidos/{pid}/transicion", json={"estado": estado}, headers=adm)
        assert r.status_code == 200 and r.json()["estado"] == estado
    assert len(r.json()["eventos"]) == 5


def test_transicion_invalida_409_y_permisos_403(client):
    cli = cabeceras(client, "cervantes", "cliente@cervantes.test")
    pid = apartar(client, cli, primer_libro(client, cli)["id"]).json()["id"]
    assert client.post(f"/pedidos/{pid}/transicion", json={"estado": "EMPACADO"}, headers=cli).status_code == 403
    adm = cabeceras(client, "cervantes", "admin@cervantes.test")
    assert client.post(f"/pedidos/{pid}/transicion", json={"estado": "ENVIADO"}, headers=adm).status_code == 409


def test_cancelar_devuelve_stock(client):
    cli = cabeceras(client, "cervantes", "cliente@cervantes.test")
    libro = primer_libro(client, cli)
    pid = apartar(client, cli, libro["id"], 3).json()["id"]
    client.post(f"/pedidos/{pid}/transicion", json={"estado": "CANCELADO"}, headers=cli)
    assert primer_libro(client, cli)["stock"] == libro["stock"]


def test_stock_insuficiente(client):
    cli = cabeceras(client, "cervantes", "cliente@cervantes.test")
    libro = primer_libro(client, cli)
    assert libro["stock"] < 20
    assert apartar(client, cli, libro["id"], 20).status_code == 409


def test_apartado_vencido_se_expira(client):
    cli = cabeceras(client, "cervantes", "cliente@cervantes.test")
    adm = cabeceras(client, "cervantes", "admin@cervantes.test")
    libro = primer_libro(client, cli)
    pid = apartar(client, cli, libro["id"], 2).json()["id"]
    with SessionLocal() as db:
        db.execute(update(Pedido).where(Pedido.id == pid).values(expira_en=ahora() - timedelta(minutes=1)))
        db.commit()
    assert client.post("/pedidos/expirar", headers=adm).json()["expirados"] >= 1
    assert client.get(f"/pedidos/{pid}", headers=cli).json()["estado"] == "EXPIRADO"
    assert primer_libro(client, cli)["stock"] == libro["stock"]


def test_aislamiento_entre_tenants(client):
    cli = cabeceras(client, "cervantes", "cliente@cervantes.test")
    # token de cervantes usado contra borges
    r = client.get("/auth/yo", headers={**cli, "X-Tenant": "borges"})
    assert r.status_code == 403
    pid = apartar(client, cli, primer_libro(client, cli)["id"]).json()["id"]
    otro = cabeceras(client, "borges", "admin@borges.test")
    assert client.get(f"/pedidos/{pid}", headers=otro).status_code == 404
