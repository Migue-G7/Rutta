<?php
declare(strict_types=1);

class Usuario implements SuscriptorViaje
{
    protected string $id;
    protected string $nombre;
    protected string $email;
    protected string $telefono;

    public function __construct(
        protected PDO $db,
        string $id,
        string $nombre,
        string $email,
        string $telefono = ''
    ) {
        $this->id = $id;
        $this->nombre = $nombre;
        $this->email = $email;
        $this->telefono = $telefono;
    }

    public function actualizar(Viaje $viaje): void
    {
        $mensaje = sprintf(
            'El viaje %s → %s cambió. Salida: %s; estado: %s.',
            $viaje->origen,
            $viaje->destino,
            $viaje->fechaHoraSalida,
            $viaje->estado
        );
        $query = $this->db->prepare(
            'INSERT INTO notificacion (id_usuario, id_viaje, mensaje)
             VALUES (:usuario, :viaje, :mensaje)'
        );
        $query->execute(['usuario' => $this->id, 'viaje' => $viaje->idViaje, 'mensaje' => $mensaje]);
    }
}

final class Pasajero extends Usuario
{
    public function registrarViaje(string $idViaje): void
    {
        $this->db->beginTransaction();
        try {
            $query = $this->db->prepare(
                'SELECT cuposdisponibles, estado, id_transportista
                 FROM viaje WHERE idviaje = :id FOR UPDATE'
            );
            $query->execute(['id' => $idViaje]);
            $viaje = $query->fetch();
            if (!$viaje || !in_array($viaje['estado'], ['Publicado', 'Confirmado'], true)
                || (int) $viaje['cuposdisponibles'] < 1) {
                throw new DomainException('Este viaje ya no tiene cupos disponibles.');
            }
            if ((string) $viaje['id_transportista'] === $this->id) {
                throw new DomainException('No puedes reservar tu propio viaje.');
            }
            $exists = $this->db->prepare(
                'SELECT 1 FROM reserva_viaje WHERE id_pasajero = :pasajero AND id_viaje = :viaje'
            );
            $exists->execute(['pasajero' => $this->id, 'viaje' => $idViaje]);
            if ($exists->fetchColumn()) {
                throw new DomainException('Ya estás suscrito a este viaje.');
            }

            $insert = $this->db->prepare(
                'INSERT INTO reserva_viaje (id_pasajero, id_viaje) VALUES (:pasajero, :viaje)'
            );
            $insert->execute(['pasajero' => $this->id, 'viaje' => $idViaje]);
            $cupos = (int) $viaje['cuposdisponibles'] - 1;
            $estado = $cupos === 0 ? 'Completo' : 'Confirmado';
            $update = $this->db->prepare(
                'UPDATE viaje SET cuposdisponibles = :cupos, estado = :estado WHERE idviaje = :id'
            );
            $update->execute(['cupos' => $cupos, 'estado' => $estado, 'id' => $idViaje]);
            $this->db->commit();
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        }
    }

    public function cancelarViaje(string $idViaje): void
    {
        $this->db->beginTransaction();
        try {
            $lock = $this->db->prepare('SELECT estado FROM viaje WHERE idviaje = :viaje FOR UPDATE');
            $lock->execute(['viaje' => $idViaje]);
            $estadoActual = $lock->fetchColumn();
            if ($estadoActual === false) {
                throw new DomainException('No se encontró el viaje.');
            }
            if (in_array($estadoActual, ['Cancelado', 'En curso', 'Finalizado'], true)) {
                throw new DomainException('Ya no puedes salir de este viaje.');
            }
            $delete = $this->db->prepare(
                'DELETE FROM reserva_viaje WHERE id_pasajero = :pasajero AND id_viaje = :viaje'
            );
            $delete->execute(['pasajero' => $this->id, 'viaje' => $idViaje]);
            if ($delete->rowCount() === 0) {
                throw new DomainException('No tienes una reserva para este viaje.');
            }
            $count = $this->db->prepare('SELECT COUNT(*) FROM reserva_viaje WHERE id_viaje = :viaje');
            $count->execute(['viaje' => $idViaje]);
            $estado = (int) $count->fetchColumn() > 0 ? 'Confirmado' : 'Publicado';
            $update = $this->db->prepare(
                'UPDATE viaje SET cuposdisponibles = cuposdisponibles + 1, estado = :estado WHERE idviaje = :id'
            );
            $update->execute(['estado' => $estado, 'id' => $idViaje]);
            $this->db->commit();
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        }
    }
}

final class Transportista extends Usuario
{
    public function publicarViaje(array $datos): string
    {
        $origen = trim((string) ($datos['origen'] ?? ''));
        $destino = trim((string) ($datos['destino'] ?? ''));
        $salida = trim((string) ($datos['fecha_hora_salida'] ?? ''));
        $cupos = filter_var($datos['cupos'] ?? null, FILTER_VALIDATE_INT);
        $aporte = filter_var($datos['aporte_cupo'] ?? null, FILTER_VALIDATE_FLOAT);
        if ($origen === '' || $destino === '' || $salida === '' || !$cupos || $cupos < 1 || $cupos > 8
            || $aporte === false || $aporte <= 0) {
            throw new InvalidArgumentException('Completa los datos del viaje.');
        }

        $vehicle = $this->db->prepare(
            'SELECT placa FROM vehiculo WHERE id_transportista = :id ORDER BY placa LIMIT 1'
        );
        $vehicle->execute(['id' => $this->id]);
        if (!$vehicle->fetchColumn()) {
            throw new DomainException('Registra un vehículo para publicar viajes.');
        }

        $idViaje = 'V' . strtoupper(bin2hex(random_bytes(4)));
        $query = $this->db->prepare(
            "INSERT INTO viaje (idviaje, origen, destino, fechahorasalida, aportecupo,
                                cuposdisponibles, estado, id_transportista)
             VALUES (:id, :origen, :destino, :salida, :aporte, :cupos, 'Publicado', :transportista)"
        );
        $query->execute([
            'id' => $idViaje,
            'origen' => $origen,
            'destino' => $destino,
            'salida' => (new DateTimeImmutable($salida))->format('Y-m-d H:i:s'),
            'aporte' => $aporte,
            'cupos' => $cupos,
            'transportista' => $this->id,
        ]);
        return $idViaje;
    }

    public function actualizarHora(string $idViaje, string $nuevaHora): void
    {
        $this->modificarViaje($idViaje, function (Viaje $viaje) use ($nuevaHora): void {
            $viaje->actualizarHora($nuevaHora);
        });
    }

    public function cancelarViaje(string $idViaje): void
    {
        $this->modificarViaje($idViaje, static function (Viaje $viaje): void {
            $viaje->actualizarEstado('Cancelado');
        });
    }

    private function modificarViaje(string $idViaje, callable $cambio): void
    {
        $this->db->beginTransaction();
        try {
            $cambio($this->cargarViaje($idViaje));
            $this->db->commit();
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        }
    }

    private function cargarViaje(string $idViaje): Viaje
    {
        $query = $this->db->prepare(
            'SELECT * FROM viaje             WHERE idviaje = :id AND id_transportista = :transportista
            FOR UPDATE'
        );
        $query->execute(['id' => $idViaje, 'transportista' => $this->id]);
        $row = $query->fetch();
        if (!$row) {
            throw new DomainException('No se encontró un viaje de este transportista.');
        }

        $viaje = new Viaje(
            $this->db,
            (string) $row['idviaje'],
            (string) $row['origen'],
            (string) $row['destino'],
            (string) $row['fechahorasalida'],
            (int) $row['cuposdisponibles'],
            (string) $row['aportecupo'],
            (string) $row['estado']
        );
        $passengers = $this->db->prepare(
            'SELECT u.id, u.nombre, u.email,
                    COALESCE((SELECT telefono FROM usuario_telefono WHERE id_usuario = u.id LIMIT 1), \'\') AS telefono
             FROM reserva_viaje r
             JOIN pasajero p ON p.id = r.id_pasajero
             JOIN usuario u ON u.id = p.id
             WHERE r.id_viaje = :viaje'
        );
        $passengers->execute(['viaje' => $idViaje]);
        foreach ($passengers->fetchAll() as $row) {
            $viaje->suscribirse(new Pasajero(
                $this->db,
                (string) $row['id'],
                (string) $row['nombre'],
                (string) $row['email'],
                (string) $row['telefono']
            ));
        }
        return $viaje;
    }
}
