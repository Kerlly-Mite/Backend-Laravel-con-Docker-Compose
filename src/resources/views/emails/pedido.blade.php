<!DOCTYPE html>
<html lang="es">
<body style="font-family: Arial, sans-serif; color:#1f2a44;">
    <h2>Hola, {{ $pedido->cliente->name }}</h2>
    <p>Tu pedido <strong>{{ $pedido->codigo }}</strong> ahora está <strong>{{ $etiqueta }}</strong>.</p>
    <ul>
        @foreach ($pedido->items as $item)
            <li>{{ $item->cantidad }} × {{ $item->libro->titulo }} — ${{ number_format($item->subtotal(), 2) }}</li>
        @endforeach
    </ul>
    <p><strong>Total: ${{ number_format((float) $pedido->total, 2) }}</strong></p>
    <p style="color:#6b7a99;">Gracias por comprar en LibroFlow.</p>
</body>
</html>
