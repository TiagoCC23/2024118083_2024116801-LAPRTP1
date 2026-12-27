<?php

namespace Tests\Unit;

use App\Mail\ReservaAprovada;
use App\Mail\ReservaCriada;
use App\Models\Reserva;
use PHPUnit\Framework\TestCase;

class MailablesTest extends TestCase
{
    public function test_reserva_criada_envelope_and_content(): void
    {
        $reserva = new Reserva();
        $mailable = new ReservaCriada($reserva);

        $envelope = $mailable->envelope();
        $content = $mailable->content();

        $this->assertSame('Confirmação do Pedido de Reserva - UFP Salas', $envelope->subject);
        $this->assertSame('emails.reserva-criada', $content->view);
    }

    public function test_reserva_aprovada_envelope_and_content(): void
    {
        $reserva = new Reserva();
        $mailable = new ReservaAprovada($reserva);

        $envelope = $mailable->envelope();
        $content = $mailable->content();

        $this->assertSame('Reserva Aprovada - UFP Salas', $envelope->subject);
        $this->assertSame('emails.reserva-aprovada', $content->view);
    }
}
