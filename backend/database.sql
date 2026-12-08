/* Creación de Tablas*/

-- Tabla Usuario
CREATE TABLE USUARIO (
	id VARCHAR(10),
	nombre VARCHAR(100) NOT NULL,
	email VARCHAR(100) NOT NULL CONSTRAINT uq_emailUsuario UNIQUE,
	CONSTRAINT pk_idUsuario PRIMARY KEY (id)
);

-- Creación de atributos multivalorados
CREATE TABLE USUARIO_TELEFONO (
	id_usuario VARCHAR(10) NOT NULL,
	telefono VARCHAR(20) NOT NULL,
	CONSTRAINT fk_idtelusuario FOREIGN KEY (id_usuario) REFERENCES USUARIO(id),
	CONSTRAINT pk_telUsuario PRIMARY KEY (telefono, id_usuario)
);

-- Especializaciones
CREATE TABLE TRANSPORTISTA (
	id VARCHAR(10),
	licenciaConduccion VARCHAR(20) NOT NULL CONSTRAINT uq_licenciaTransportista UNIQUE,
	CONSTRAINT pk_idTransportista PRIMARY KEY (id),
	CONSTRAINT fk_idTransportista FOREIGN KEY (id) REFERENCES USUARIO(id)
);

CREATE TABLE PASAJERO (
	id VARCHAR(10),
	CONSTRAINT pk_idPasajero PRIMARY KEY (id),
	CONSTRAINT fk_idPasajero FOREIGN KEY (id) REFERENCES USUARIO(id)
);

-- Tabla Vehiculo
CREATE TABLE VEHICULO (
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
CREATE TABLE VIAJE (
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
CREATE TABLE RESERVA_VIAJE (
	id_pasajero VARCHAR(10) NOT NULL,
	id_viaje VARCHAR(10) NOT NULL,
	fechaReserva TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
	CONSTRAINT pk_reservaViaje PRIMARY KEY (id_pasajero, id_viaje),
	CONSTRAINT fk_reservaPasajero FOREIGN KEY (id_pasajero) REFERENCES PASAJERO(id),
	CONSTRAINT fk_reservaViaje FOREIGN KEY (id_viaje) REFERENCES VIAJE(idViaje)
);

-- Tabla Notificación (Almacena las alertas emitidas por el Observer)
CREATE TABLE NOTIFICACION (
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
CREATE TABLE REPORTE (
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
CREATE TABLE CALIFICACION (
	idCalificacion VARCHAR(10),
	puntaje INT NOT NULL CHECK (puntaje BETWEEN 1 AND 5),
	comentarios VARCHAR(1000) NULL,
	fecha DATE NOT NULL DEFAULT CURRENT_DATE,
	id_pasajero VARCHAR(10) NOT NULL,
	CONSTRAINT pk_idCalificacion PRIMARY KEY (idCalificacion),
	CONSTRAINT fk_idPasCalificacion FOREIGN KEY (id_pasajero) REFERENCES PASAJERO(id)
);

-- Datos mínimos para demostrar la suscripción y las notificaciones Observer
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
	('V001', 'Politécnico JIC', 'Parque de Envigado',
	 CURRENT_DATE + INTERVAL '1 day' + INTERVAL '07:30', 9000, 3, 'Publicado', 'U001')
ON CONFLICT (idViaje) DO NOTHING;

INSERT INTO VIAJE
	(idViaje, origen, destino, fechaHoraSalida, aporteCupo, cuposDisponibles, estado, id_transportista)
VALUES
	('V008', 'Universidad de Antioquia', 'Laureles',
	 CURRENT_DATE - INTERVAL '1 day' + INTERVAL '08:00', 7500, 3, 'Finalizado', 'U001')
ON CONFLICT (idViaje) DO NOTHING;

INSERT INTO RESERVA_VIAJE (id_pasajero, id_viaje)
VALUES ('U002', 'V008')
ON CONFLICT (id_pasajero, id_viaje) DO NOTHING;

INSERT INTO VIAJE
	(idViaje, origen, destino, fechaHoraSalida, aporteCupo, cuposDisponibles, estado, id_transportista)
VALUES
	('V002', 'Laureles', 'Universidad de Antioquia',
	 CURRENT_DATE + INTERVAL '1 day' + INTERVAL '08:15', 7500, 3, 'Publicado', 'U001'),
	('V003', 'Ciudad del Río', 'El Poblado',
	 CURRENT_DATE + INTERVAL '1 day' + INTERVAL '09:00', 6000, 2, 'Publicado', 'U001'),
	('V004', 'Parque de Envigado', 'Politécnico JIC',
	 CURRENT_DATE + INTERVAL '1 day' + INTERVAL '10:30', 9000, 4, 'Publicado', 'U001'),
	('V005', 'Estadio', 'El Poblado',
	 CURRENT_DATE + INTERVAL '1 day' + INTERVAL '13:15', 8000, 3, 'Publicado', 'U001'),
	('V006', 'El Poblado', 'Laureles',
	 CURRENT_DATE + INTERVAL '1 day' + INTERVAL '15:45', 8500, 2, 'Publicado', 'U001'),
	('V007', 'Laureles', 'Parque de Envigado',
	 CURRENT_DATE + INTERVAL '1 day' + INTERVAL '18:20', 7000, 3, 'Publicado', 'U001')
ON CONFLICT (idViaje) DO NOTHING;

INSERT INTO VIAJE
	(idViaje, origen, destino, fechaHoraSalida, aporteCupo, cuposDisponibles, estado, id_transportista)
VALUES
	('V009', 'Ciudad del Río', 'El Poblado',
	 CURRENT_DATE + INTERVAL '1 day' + INTERVAL '08:00', 7000, 3, 'Publicado', 'U003'),
	('V010', 'Laureles', 'Universidad de Antioquia',
	 CURRENT_DATE + INTERVAL '1 day' + INTERVAL '08:45', 6000, 3, 'Publicado', 'U004'),
	('V011', 'Parque de Envigado', 'Politécnico JIC',
	 CURRENT_DATE + INTERVAL '1 day' + INTERVAL '09:30', 8500, 2, 'Publicado', 'U005'),
	('V012', 'Estadio', 'El Poblado',
	 CURRENT_DATE + INTERVAL '1 day' + INTERVAL '10:15', 7500, 4, 'Publicado', 'U006')
ON CONFLICT (idViaje) DO NOTHING;