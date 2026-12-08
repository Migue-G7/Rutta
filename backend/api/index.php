<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/../observer/SuscriptorViaje.php';
require_once __DIR__ . '/../modulos/viajes/Viaje.php';
require_once __DIR__ . '/../modulos/Usuario.php';

function respond(mixed $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function body(): array
{
    $data = json_decode((string) file_get_contents('php://input'), true);
    if (!is_array($data)) {
        throw new InvalidArgumentException('Solicitud JSON no válida.');
    }
    return $data;
}

function findUser(PDO $db, string $id, string $role): Usuario
{
    $table = $role === 'TRANSPORTISTA' ? 'transportista' : 'pasajero';
    $query = $db->prepare(
        'SELECT u.id, u.nombre, u.email,
                COALESCE((SELECT telefono FROM usuario_telefono WHERE id_usuario = u.id LIMIT 1), \'\') AS telefono
         FROM usuario u JOIN ' . $table . ' r ON r.id = u.id
         WHERE u.id = :id'
    );
    $query->execute(['id' => $id]);
    $row = $query->fetch();
    if (!$row) {
        throw new DomainException('Usuario no encontrado para ese rol.');
    }

    $class = $role === 'TRANSPORTISTA' ? Transportista::class : Pasajero::class;
    return new $class($db, (string) $row['id'], (string) $row['nombre'], (string) $row['email'], (string) $row['telefono']);
}

try {
    $db = getConnection();
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $action = (string) ($_GET['action'] ?? '');

    if ($method === 'GET' && $action === 'users') {
        $query = $db->query(
            "SELECT u.id, u.nombre,
                    CASE WHEN t.id IS NOT NULL THEN 'TRANSPORTISTA' ELSE 'PASAJERO' END AS rol
             FROM usuario u
             LEFT JOIN transportista t ON t.id = u.id
             LEFT JOIN pasajero p ON p.id = u.id
             WHERE u.id IN ('U001', 'U002')
               AND (t.id IS NOT NULL OR p.id IS NOT NULL)
             ORDER BY u.nombre"
        );
        respond($query->fetchAll());
    }

    if ($method === 'GET' && $action === 'rides') {
        $query = $db->query(
            "SELECT v.idviaje AS id, v.origen, v.destino, v.fechahorasalida AS fecha_hora_salida,
                    v.aportecupo AS aporte_cupo, v.cuposdisponibles AS cupos_disponibles,
                    v.estado, u.id AS transportista_id, u.nombre AS transportista,
                    COALESCE((SELECT modelo || ' ' || marca FROM vehiculo WHERE id_transportista = u.id LIMIT 1), 'RUTTA') AS vehiculo
             FROM viaje v JOIN usuario u ON u.id = v.id_transportista
             WHERE v.estado IN ('Publicado', 'Confirmado') AND v.cuposdisponibles > 0
               AND v.fechahorasalida >= CURRENT_TIMESTAMP
             ORDER BY v.fechahorasalida"
        );
        respond($query->fetchAll());
    }

    if ($method === 'GET' && $action === 'trips') {
        $userId = trim((string) ($_GET['user_id'] ?? ''));
        $role = (string) ($_GET['role'] ?? '');
        if ($userId === '' || !in_array($role, ['TRANSPORTISTA', 'PASAJERO'], true)) {
            throw new InvalidArgumentException('Usuario o rol no válido.');
        }
        $sql = $role === 'TRANSPORTISTA'
            ? "SELECT v.idviaje AS id, v.origen, v.destino, v.fechahorasalida AS fecha_hora_salida,
                      v.aportecupo AS aporte_cupo, v.cuposdisponibles AS cupos_disponibles,
                      v.estado, u.nombre AS transportista,
                      (SELECT COUNT(*) FROM reserva_viaje r WHERE r.id_viaje = v.idviaje) AS cupos_reservados
               FROM viaje v JOIN usuario u ON u.id = v.id_transportista
               WHERE v.id_transportista = :usuario ORDER BY v.fechahorasalida"
            : "SELECT v.idviaje AS id, v.origen, v.destino, v.fechahorasalida AS fecha_hora_salida,
                      v.aportecupo AS aporte_cupo, v.cuposdisponibles AS cupos_disponibles,
                      v.estado, u.nombre AS transportista, 1 AS mis_cupos
               FROM reserva_viaje r JOIN viaje v ON v.idviaje = r.id_viaje
               JOIN usuario u ON u.id = v.id_transportista
               WHERE r.id_pasajero = :usuario ORDER BY v.fechahorasalida";
        $query = $db->prepare($sql);
        $query->execute(['usuario' => $userId]);
        respond($query->fetchAll());
    }

    if ($method === 'POST' && $action === 'publish') {
        $data = body();
        $user = findUser($db, (string) ($data['usuario_id'] ?? ''), 'TRANSPORTISTA');
        if (!$user instanceof Transportista) {
            throw new DomainException('Se requiere un transportista.');
        }
        respond(['id' => $user->publicarViaje($data)], 201);
    }

    if ($method === 'POST' && in_array($action, ['reserve', 'cancel-reservation'], true)) {
        $data = body();
        $passenger = findUser($db, (string) ($data['pasajero_id'] ?? ''), 'PASAJERO');
        if (!$passenger instanceof Pasajero) {
            throw new DomainException('Se requiere un pasajero.');
        }
        if ($action === 'reserve') {
            $passenger->registrarViaje((string) ($data['viaje_id'] ?? ''));
        } else {
            $passenger->cancelarViaje((string) ($data['viaje_id'] ?? ''));
        }
        respond(['ok' => true]);
    }

    if ($method === 'POST' && in_array($action, ['change-time', 'cancel'], true)) {
        $data = body();
        $driver = findUser($db, (string) ($data['usuario_id'] ?? ''), 'TRANSPORTISTA');
        if (!$driver instanceof Transportista) {
            throw new DomainException('Se requiere un transportista.');
        }
        if ($action === 'change-time') {
            $driver->actualizarHora((string) ($data['viaje_id'] ?? ''), (string) ($data['fecha_hora_salida'] ?? ''));
        } else {
            $driver->cancelarViaje((string) ($data['viaje_id'] ?? ''));
        }
        respond(['ok' => true]);
    }

    if ($method === 'GET' && $action === 'notifications') {
        $userId = (string) ($_GET['user_id'] ?? '');
        $query = $db->prepare(
            'SELECT idnotificacion AS id, id_viaje AS viaje_id, mensaje, fecha AS creada_en, leida
             FROM notificacion WHERE id_usuario = :usuario ORDER BY fecha DESC LIMIT 25'
        );
        $query->execute(['usuario' => $userId]);
        $items = $query->fetchAll();
        $count = $db->prepare('SELECT COUNT(*) FROM notificacion WHERE id_usuario = :usuario AND leida = FALSE');
        $count->execute(['usuario' => $userId]);
        respond(['items' => $items, 'no_leidas' => (int) $count->fetchColumn()]);
    }

    if ($method === 'POST' && $action === 'notification-read') {
        $data = body();
        $query = $db->prepare('UPDATE notificacion SET leida = TRUE WHERE id_usuario = :usuario');
        $query->execute(['usuario' => (string) ($data['user_id'] ?? '')]);
        respond(['ok' => true]);
    }

    respond(['error' => 'Acción no encontrada.'], 404);
} catch (InvalidArgumentException | DomainException $error) {
    respond(['error' => $error->getMessage()], 422);
} catch (Throwable $error) {
    error_log('[RUTTA] ' . $error->getMessage());
    respond(['error' => 'No se pudo completar la acción. Revisa los datos del viaje.'], 500);
}
