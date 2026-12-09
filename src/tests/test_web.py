from fastapi.testclient import TestClient

from app.main import app


def entrar(email, tenant="cervantes"):
    c = TestClient(app)
    r = c.post("/login", data={"tenant": tenant, "email": email, "password": "password"})
    assert r.status_code == 200 and "Panel" in r.text
    return c


def test_sin_sesion_redirige_al_login(client):
    r = TestClient(app).get("/panel", follow_redirects=False)
    assert r.status_code == 303 and r.headers["location"] == "/login"


def test_login_incorrecto(client):
    r = TestClient(app).post("/login", data={"tenant": "cervantes", "email": "x@x.com", "password": "mal"})
    assert r.status_code == 401 and "incorrectos" in r.text


def test_cliente_aparta_y_admin_lo_ve_en_el_tablero(client):
    cli = entrar("cliente@cervantes.test")
    r = cli.post("/catalogo/3/apartar", data={"cantidad": 1})
    assert r.status_code == 200 and "Apartado listo" in r.text
    adm = entrar("admin@cervantes.test")
    assert "Tablero de pedidos" in adm.get("/ordenes").text


def test_cliente_no_entra_a_secciones_de_admin(client):
    cli = entrar("cliente@cervantes.test")
    r = cli.post("/ordenes/expirar")
    assert "solo para el administrador" in r.text


def test_registro_valida_campos(client):
    r = TestClient(app).post("/registro", data={"tenant": "cervantes", "nombre": "A", "email": "mal",
                                                 "password": "123", "confirmar": "456"})
    assert r.status_code == 422 and "no válido" in r.text
