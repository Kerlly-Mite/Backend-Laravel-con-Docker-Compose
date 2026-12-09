import pytest

from app import workflow


def test_camino_feliz():
    for a, b in [("APARTADO", "PAGADO"), ("PAGADO", "EMPACADO"), ("EMPACADO", "ENVIADO"),
                 ("ENVIADO", "ENTREGADO"), ("ENTREGADO", "DEVUELTO")]:
        workflow.validar(a, b)


@pytest.mark.parametrize("a,b", [("APARTADO", "ENVIADO"), ("ENTREGADO", "PAGADO"),
                                 ("CANCELADO", "PAGADO"), ("EXPIRADO", "APARTADO")])
def test_transiciones_invalidas(a, b):
    with pytest.raises(workflow.TransicionInvalida):
        workflow.validar(a, b)


def test_estados_finales_no_tienen_salida():
    for final in ("EXPIRADO", "CANCELADO", "DEVUELTO"):
        assert workflow.TRANSICIONES[final] == set()
