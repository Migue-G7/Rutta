/* Creación de Tablas*/

BEGIN;

-- Tabla Usuario
CREATE TABLE IF NOT EXISTS USUARIO (
	id VARCHAR(10),
	nombre VARCHAR(100) NOT NULL,
	email VARCHAR(100) NOT NULL CONSTRAINT uq_emailUsuario UNIQUE,
	CONSTRAINT pk_idUsuario PRIMARY KEY (id)
);

-- Creación de atributos multivalorados
CREATE TABLE IF NOT EXISTS USUARIO_TELEFONO (
	id_usuario VARCHAR(10) NOT NULL,
	telefono VARCHAR(20) NOT NULL,
	CONSTRAINT fk_idtelusuario FOREIGN KEY (id_usuario) REFERENCES USUARIO(id),
	CONSTRAINT pk_telUsuario PRIMARY KEY (telefono, id_usuario)
);

-- Especializaciones
CREATE TABLE IF NOT EXISTS TRANSPORTISTA (
	id VARCHAR(10),
	licenciaConduccion VARCHAR(20) NOT NULL CONSTRAINT uq_licenciaTransportista UNIQUE,
	CONSTRAINT pk_idTransportista PRIMARY KEY (id),
	CONSTRAINT fk_idTransportista FOREIGN KEY (id) REFERENCES USUARIO(id)
);

CREATE TABLE IF NOT EXISTS PASAJERO (
	id VARCHAR(10),
	CONSTRAINT pk_idPasajero PRIMARY KEY (id),
	CONSTRAINT fk_idPasajero FOREIGN KEY (id) REFERENCES USUARIO(id)
);

-- Tabla Vehiculo
CREATE TABLE IF NOT EXISTS VEHICULO (
	placa VARCHAR(20),
	modelo VARCHAR(50) NOT NULL,
	marca VARCHAR(50) NOT NULL,
	color VARCHAR(30) NOT NULL,
	capacidad INT NOT NULL CHECK (capacidad > 0),
	id_transportista VARCHAR(10) NOT NULL,
	CONSTRAINT pk_placa PRIMARY KEY (placa),
	CONSTRAINT fk_idVehTransportista FOREIGN KEY (id_transportista) REFERENCES TRANSPORTISTA(id)
);

-- Tabla Viaje (Se agrega fechaHoraSalida para el caso de uso Observer)
CREATE TABLE IF NOT EXISTS VIAJE (
	idViaje VARCHAR(10),
	origen VARCHAR(100) NOT NULL,
	destino VARCHAR(100) NOT NULL,
	fechaHoraSalida TIMESTAMP NOT NULL,
	aporteCupo DECIMAL(10,2) NOT NULL CHECK (aporteCupo > 0),
	cuposDisponibles INT NOT NULL CHECK (cuposDisponibles >= 0),
	estado VARCHAR(50) NOT NULL DEFAULT 'Publicado'
		CHECK (estado IN ('Publicado', 'Completo', 'Confirmado', 'En curso', 'Finalizado', 'Cancelado')),
	id_transportista VARCHAR(10) NOT NULL,
	CONSTRAINT pk_idViaje PRIMARY KEY (idViaje),
	CONSTRAINT fk_idTranspViaje FOREIGN KEY (id_transportista) REFERENCES TRANSPORTISTA(id)
);

-- Relación N a N entre Viaje y Pasajero (Actúa como lista de suscriptores persistente)
CREATE TABLE IF NOT EXISTS RESERVA_VIAJE (
	id_pasajero VARCHAR(10) NOT NULL,
	id_viaje VARCHAR(10) NOT NULL,
	fechaReserva TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
	CONSTRAINT pk_reservaViaje PRIMARY KEY (id_pasajero, id_viaje),
	CONSTRAINT fk_reservaPasajero FOREIGN KEY (id_pasajero) REFERENCES PASAJERO(id),
	CONSTRAINT fk_reservaViaje FOREIGN KEY (id_viaje) REFERENCES VIAJE(idViaje)
);

-- Tabla Notificación (Almacena las alertas emitidas por el Observer)
CREATE TABLE IF NOT EXISTS NOTIFICACION (
	idNotificacion SERIAL PRIMARY KEY,
	id_usuario VARCHAR(10) NOT NULL,
	id_viaje VARCHAR(10) NOT NULL,
	mensaje VARCHAR(500) NOT NULL,
	fecha TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
	leida BOOLEAN DEFAULT FALSE,
	CONSTRAINT fk_notifUsuario FOREIGN KEY (id_usuario) REFERENCES USUARIO(id),
	CONSTRAINT fk_notifViaje FOREIGN KEY (id_viaje) REFERENCES VIAJE(idViaje)
);

-- Tabla Reporte
CREATE TABLE IF NOT EXISTS REPORTE (
	idReporte VARCHAR(10),
	fecha DATE NOT NULL DEFAULT CURRENT_DATE,
	descripcion VARCHAR(1000) NOT NULL,
	estado VARCHAR(50) NOT NULL DEFAULT 'Pendiente'
		CHECK (estado IN ('Pendiente', 'En revisión', 'Resuelto', 'Rechazado')),
	id_pasajero VARCHAR(10) NOT NULL,
	CONSTRAINT pk_idReporte PRIMARY KEY (idReporte),
	CONSTRAINT fk_idPasReporte FOREIGN KEY (id_pasajero) REFERENCES PASAJERO(id)
);

-- Tabla Calificación
CREATE TABLE IF NOT EXISTS CALIFICACION (
	idCalificacion VARCHAR(10),
	puntaje INT NOT NULL CHECK (puntaje BETWEEN 1 AND 5),
	comentarios VARCHAR(1000) NULL,
	fecha DATE NOT NULL DEFAULT CURRENT_DATE,
	id_pasajero VARCHAR(10) NOT NULL,
	CONSTRAINT pk_idCalificacion PRIMARY KEY (idCalificacion),
	CONSTRAINT fk_idPasCalificacion FOREIGN KEY (id_pasajero) REFERENCES PASAJERO(id)
);

-- Reinicia los viajes que aparecen en la búsqueda y sus datos dependientes.
DELETE FROM NOTIFICACION n
USING VIAJE v
WHERE n.id_viaje = v.idviaje
  AND v.estado IN ('Publicado', 'Confirmado')
  AND v.cuposdisponibles > 0
  AND v.fechahorasalida >= CURRENT_TIMESTAMP;

DELETE FROM RESERVA_VIAJE r
USING VIAJE v
WHERE r.id_viaje = v.idviaje
  AND v.estado IN ('Publicado', 'Confirmado')
  AND v.cuposdisponibles > 0
  AND v.fechahorasalida >= CURRENT_TIMESTAMP;

DELETE FROM VIAJE
WHERE estado IN ('Publicado', 'Confirmado')
  AND cuposdisponibles > 0
  AND fechahorasalida >= CURRENT_TIMESTAMP;

INSERT INTO USUARIO (id, nombre, email) VALUES
	('U001', 'Carlos Mendoza', 'carlos@rutta.local'),
	('U002', 'Ana Sofía', 'ana@rutta.local')
ON CONFLICT (id) DO NOTHING;

INSERT INTO USUARIO (id, nombre, email) VALUES
	('U003', 'Valentina Gómez', 'valentina.gomez@rutta.local'),
	('U004', 'Andrés Muñoz', 'andres.munoz@rutta.local'),
	('U005', 'Laura Castaño', 'laura.castano@rutta.local'),
	('U006', 'Mateo Restrepo', 'mateo.restrepo@rutta.local')
ON CONFLICT (id) DO NOTHING;

INSERT INTO TRANSPORTISTA (id, licenciaConduccion) VALUES
	('U001', 'LIC-RUTTA-001'),
	('U003', 'LIC-RUTTA-003'),
	('U004', 'LIC-RUTTA-004'),
	('U005', 'LIC-RUTTA-005'),
	('U006', 'LIC-RUTTA-006')
ON CONFLICT (id) DO NOTHING;

INSERT INTO PASAJERO (id) VALUES ('U002')
ON CONFLICT (id) DO NOTHING;

INSERT INTO VEHICULO (placa, modelo, marca, color, capacidad, id_transportista)
VALUES ('RUTTA001', 'Logan', 'Renault', 'Gris', 4, 'U001')
ON CONFLICT (placa) DO NOTHING;

INSERT INTO VIAJE
	(idViaje, origen, destino, fechaHoraSalida, aporteCupo, cuposDisponibles, estado, id_transportista)
VALUES
	('V009', 'Ciudad del Río', 'El Poblado',
	 CURRENT_DATE + INTERVAL '4 days' + INTERVAL '08:00', 7000, 3, 'Publicado', 'U003'),
	('V010', 'Laureles', 'Universidad de Antioquia',
	 CURRENT_DATE + INTERVAL '5 days' + INTERVAL '08:45', 6000, 3, 'Publicado', 'U004'),
	('V011', 'Parque de Envigado', 'Politécnico JIC',
	 CURRENT_DATE + INTERVAL '6 days' + INTERVAL '09:30', 8500, 2, 'Publicado', 'U005'),
	('V012', 'Estadio', 'El Poblado',
	 CURRENT_DATE + INTERVAL '7 days' + INTERVAL '10:15', 7500, 4, 'Publicado', 'U006'),
	('V013', 'Politécnico JIC', 'Parque de Envigado',
	 CURRENT_DATE + INTERVAL '3 days' + INTERVAL '08:30', 9000, 3, 'Publicado', 'U001')
ON CONFLICT (idViaje) DO UPDATE SET
	origen = EXCLUDED.origen,
	destino = EXCLUDED.destino,
	fechaHoraSalida = EXCLUDED.fechaHoraSalida,
	aporteCupo = EXCLUDED.aporteCupo,
	cuposDisponibles = EXCLUDED.cuposDisponibles,
	estado = EXCLUDED.estado,
	id_transportista = EXCLUDED.id_transportista;

COMMIT;