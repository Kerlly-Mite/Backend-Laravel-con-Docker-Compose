<?php

namespace App\Mail;

use App\Enums\EstadoPedido;
use App\Models\Pedido;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class PedidoActualizado extends Mailable
{
    public function __construct(public Pedido $pedido, public string $estado)
    {
    }

    public function envelope(): Envelope
    {
        $etiqueta = EstadoPedido::from($this->estado)->etiqueta();

        return new Envelope(subject: "Tu pedido {$this->pedido->codigo}: {$etiqueta}");
    }

    public function content(): Content
    {
        return new Content(view: 'emails.pedido', with: [
            'etiqueta' => EstadoPedido::from($this->estado)->etiqueta(),
        ]);
    }
}
