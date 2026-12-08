<?php
declare(strict_types=1);

final class Viaje
{
    public string $idViaje;
    public string $origen;
    public string $destino;
    public string $fechaHoraSalida;
    public int $cuposDisponibles;
    public string $aporteCupo;
    public string $estado;
    /** @var SuscriptorViaje[] */
    public array $suscriptores = [];

    public function __construct(
        private PDO $db,
        string $idViaje,
        string $origen,
        string $destino,
        string $fechaHoraSalida,
        int $cuposDisponibles,
        string $aporteCupo,
        string $estado
    ) {
        $this->idViaje = $idViaje;
        $this->origen = $origen;
        $this->destino = $destino;
        $this->fechaHoraSalida = $fechaHoraSalida;
        $this->cuposDisponibles = $cuposDisponibles;
        $this->aporteCupo = $aporteCupo;
        $this->estado = $estado;
    }

    public function suscribirse(SuscriptorViaje $s): void
    {
        if (!in_array($s, $this->suscriptores, true)) {
            $this->suscriptores[] = $s;
        }
    }

    public function desuscribirse(SuscriptorViaje $s): void
    {
        $this->suscriptores = array_values(array_filter(
            $this->suscriptores,
            static fn (SuscriptorViaje $suscriptor): bool => $suscriptor !== $s
        ));
    }

    public function notificarSuscriptores(): void
    {
        foreach ($this->suscriptores as $s) {
            $s->actualizar($this);
        }
    }

    public function actualizarEstado(string $nuevoEstado): void
    {
        $estados = ['Publicado', 'Completo', 'Confirmado', 'En curso', 'Finalizado', 'Cancelado'];
        if (!in_array($nuevoEstado, $estados, true)) {
            throw new InvalidArgumentException('Estado de viaje no válido.');
        }

        $query = $this->db->prepare('UPDATE viaje SET estado = :estado WHERE idviaje = :id');
        $query->execute(['estado' => $nuevoEstado, 'id' => $this->idViaje]);
        $this->estado = $nuevoEstado;
        $this->notificarSuscriptores();
    }

    public function actualizarHora(string $nuevaHora): void
    {
        $hora = (new DateTimeImmutable($nuevaHora))->format('Y-m-d H:i:s');
        $query = $this->db->prepare(
            'UPDATE viaje SET fechahorasalida = :hora WHERE idviaje = :id'
        );
        $query->execute(['hora' => $hora, 'id' => $this->idViaje]);
        $this->fechaHoraSalida = $hora;
        $this->notificarSuscriptores();
    }
}
