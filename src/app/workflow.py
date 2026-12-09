"""Máquina de estados del pedido (lógica pura, sin base de datos)."""

ESTADOS = ("APARTADO", "PAGADO", "EMPACADO", "ENVIADO", "ENTREGADO",
           "EXPIRADO", "CANCELADO", "DEVUELTO")

TRANSICIONES = {
    "APARTADO": {"PAGADO", "CANCELADO", "EXPIRADO"},
    "PAGADO": {"EMPACADO", "CANCELADO"},
    "EMPACADO": {"ENVIADO"},
    "ENVIADO": {"ENTREGADO"},
    "ENTREGADO": {"DEVUELTO"},
    "EXPIRADO": set(),
    "CANCELADO": set(),
    "DEVUELTO": set(),
}

CLIENTE_PUEDE = {"PAGADO", "CANCELADO"}              # el resto es del admin
LIBERAN_STOCK = {"CANCELADO", "EXPIRADO", "DEVUELTO"}


class TransicionInvalida(Exception):
    pass


def validar(actual: str, nuevo: str) -> None:
    if nuevo not in TRANSICIONES.get(actual, set()):
        permitidas = ", ".join(sorted(TRANSICIONES.get(actual, set()))) or "ninguna"
        raise TransicionInvalida(f"No se puede pasar de {actual} a {nuevo}. Permitidas: {permitidas}")
