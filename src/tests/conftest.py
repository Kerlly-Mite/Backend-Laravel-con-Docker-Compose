import os
import tempfile

# Debe ir ANTES de importar la app: usa una base SQLite temporal
os.environ["DATABASE_URL"] = f"sqlite:///{tempfile.mkdtemp()}/test.db"

import pytest  # noqa: E402

pytest.importorskip("fastapi")
from fastapi.testclient import TestClient  # noqa: E402

from app.init_db import main as iniciar_db  # noqa: E402
from app.main import app  # noqa: E402


@pytest.fixture(scope="session")
def client():
    iniciar_db()
    with TestClient(app) as c:
        yield c


def cabeceras(client, tenant, email, password="password"):
    r = client.post("/auth/login", data={"username": email, "password": password}, headers={"X-Tenant": tenant})
    assert r.status_code == 200, r.text
    return {"Authorization": f"Bearer {r.json()['access_token']}", "X-Tenant": tenant}
