# RUTTA · Prototipo

Prototipo minimalista de carpooling con PHP y PostgreSQL. El HTML, CSS y JavaScript viven en carpetas separadas; no se crean ni modifican tablas.

## Estructura

- `frontend/html/index.html`: estructura de la interfaz.
- `frontend/css/styles.css`: estilos y diseño responsive.
- `frontend/js/app.js`: navegación, interacción y llamadas `fetch`.
- `backend/api/`: conexión PostgreSQL, configuración local y endpoint.
- `backend/observer/SuscriptorViaje.php`: contrato común de suscriptores.
- `backend/modulos/viajes/Viaje.php` y `backend/modulos/Usuario.php`: sujeto y suscriptores del patrón.
- `backend/database.sql`: esquema de referencia y datos demo.

`backend/observer` contiene la interfaz `SuscriptorViaje`. Esta interfaz define el método que un suscriptor debe implementar. `Viaje` conserva la lista de suscriptores y los avisa cuando cambia; `Pasajero` implementa el contrato y guarda la alerta. Mantener el contrato aparte permite que el viaje notifique sin depender de una implementación concreta.

## Ejecución local

1. Configura la conexión PostgreSQL en `backend/api/config.local.php` o mediante `RUTTA_DB_*`.
2. Usa la base existente con las tablas `USUARIO`, `USUARIO_TELEFONO`, `TRANSPORTISTA`, `PASAJERO`, `VEHICULO`, `VIAJE`, `RESERVA_VIAJE` y `NOTIFICACION`. `backend/database.sql` documenta el esquema original e incluye viajes demo para una base vacía; no lo ejecutes sobre una base ya creada.
3. Abre `http://localhost/rutta/`.

El selector mantiene únicamente los perfiles demo de Ana y Carlos; las tarjetas de viajes también muestran otros transportistas de ejemplo.

## Demostración rápida

1. Selecciona Pasajero: Ana Sofía y reserva Politécnico JIC → Parque de Envigado.
2. Selecciona Transportista: Carlos Mendoza, entra a Mis viajes y cambia la hora o cancela el viaje.
3. Vuelve al rol Pasajero. La campana muestra la alerta y Mis viajes refleja el cambio.
4. En Mis viajes alterna entre Próximos e Historial; como pasajero puedes salir de una reserva activa.

## Flujo de notificaciones

Como las peticiones HTTP son independientes, `Transportista` reconstruye los objetos `Pasajero` consultando las filas de `reserva_viaje` antes de modificar el viaje. `Pasajero::actualizar()` persiste cada alerta en la tabla existente `notificacion`.
