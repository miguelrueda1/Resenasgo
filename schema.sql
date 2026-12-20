CREATE TABLE IF NOT EXISTS usuarios (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nombre VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL UNIQUE,
  pass_hash VARCHAR(255) NOT NULL,
  creado DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ajustes (
  clave VARCHAR(120) PRIMARY KEY,
  valor MEDIUMTEXT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS clientes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nombre VARCHAR(190) NOT NULL,
  slug VARCHAR(120) NOT NULL UNIQUE,
  api_key VARCHAR(64) NOT NULL,
  place_id VARCHAR(255) DEFAULT NULL,
  gbp_account VARCHAR(120) DEFAULT NULL,
  gbp_location VARCHAR(120) DEFAULT NULL,
  gbp_titulo VARCHAR(255) DEFAULT NULL,
  vinculado_en DATETIME DEFAULT NULL,
  logo_url VARCHAR(500) DEFAULT NULL,
  color VARCHAR(20) DEFAULT '#1a73e8',
  email_alertas VARCHAR(190) DEFAULT NULL,
  tono TEXT,
  firma VARCHAR(190) DEFAULT NULL,
  auto_responder TINYINT(1) DEFAULT 1,
  min_estrellas_auto TINYINT DEFAULT 4,
  invit_retraso_horas INT DEFAULT 3,
  invit_asunto VARCHAR(255) DEFAULT '¿Cómo te fue en {negocio}?',
  invit_mensaje TEXT,
  widget_min_estrellas TINYINT DEFAULT 4,
  activo TINYINT(1) DEFAULT 1,
  creado DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS resenas (
  id INT AUTO_INCREMENT PRIMARY KEY,
  cliente_id INT NOT NULL,
  review_id VARCHAR(255) NOT NULL,
  google_name VARCHAR(500) NOT NULL,
  autor VARCHAR(255) DEFAULT NULL,
  foto VARCHAR(500) DEFAULT NULL,
  estrellas TINYINT NOT NULL DEFAULT 0,
  comentario TEXT,
  fecha DATETIME DEFAULT NULL,
  respuesta TEXT,
  respuesta_fecha DATETIME DEFAULT NULL,
  estado ENUM('sin_respuesta','pendiente','respondida','error') DEFAULT 'sin_respuesta',
  borrador TEXT,
  tiene_queja TINYINT(1) DEFAULT 0,
  error TEXT,
  actualizado DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uk_review (cliente_id, review_id),
  KEY k_estado (cliente_id, estado),
  CONSTRAINT fk_res_cli FOREIGN KEY (cliente_id) REFERENCES clientes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS invitaciones (
  id INT AUTO_INCREMENT PRIMARY KEY,
  cliente_id INT NOT NULL,
  nombre VARCHAR(190) DEFAULT NULL,
  email VARCHAR(190) NOT NULL,
  token VARCHAR(40) NOT NULL,
  origen VARCHAR(40) DEFAULT 'panel',
  programada DATETIME NOT NULL,
  enviada DATETIME DEFAULT NULL,
  clic DATETIME DEFAULT NULL,
  estado ENUM('pendiente','enviada','error','cancelada') DEFAULT 'pendiente',
  error TEXT,
  creado DATETIME DEFAULT CURRENT_TIMESTAMP,
  KEY k_pend (estado, programada),
  KEY k_cli_email (cliente_id, email),
  CONSTRAINT fk_inv_cli FOREIGN KEY (cliente_id) REFERENCES clientes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS clics (
  id INT AUTO_INCREMENT PRIMARY KEY,
  cliente_id INT NOT NULL,
  origen VARCHAR(20) DEFAULT 'link',
  fecha DATETIME DEFAULT CURRENT_TIMESTAMP,
  KEY k_cli (cliente_id, fecha),
  CONSTRAINT fk_cli_cli FOREIGN KEY (cliente_id) REFERENCES clientes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS publicaciones (
  id INT AUTO_INCREMENT PRIMARY KEY,
  cliente_id INT NOT NULL,
  texto TEXT NOT NULL,
  imagen_url VARCHAR(500) DEFAULT NULL,
  cta_tipo VARCHAR(30) DEFAULT NULL,
  cta_url VARCHAR(500) DEFAULT NULL,
  programada DATETIME NOT NULL,
  repetir_dias INT DEFAULT 0,
  estado ENUM('programada','publicada','error','cancelada') DEFAULT 'programada',
  google_name VARCHAR(500) DEFAULT NULL,
  publicada DATETIME DEFAULT NULL,
  error TEXT,
  creado DATETIME DEFAULT CURRENT_TIMESTAMP,
  KEY k_pend (estado, programada),
  CONSTRAINT fk_pub_cli FOREIGN KEY (cliente_id) REFERENCES clientes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS fichas_snapshot (
  id INT AUTO_INCREMENT PRIMARY KEY,
  cliente_id INT NOT NULL,
  datos MEDIUMTEXT NOT NULL,
  hash CHAR(40) NOT NULL,
  fecha DATETIME DEFAULT CURRENT_TIMESTAMP,
  KEY k_cli (cliente_id, fecha),
  CONSTRAINT fk_snap_cli FOREIGN KEY (cliente_id) REFERENCES clientes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS fichas_cambios (
  id INT AUTO_INCREMENT PRIMARY KEY,
  cliente_id INT NOT NULL,
  campo VARCHAR(80) NOT NULL,
  antes TEXT,
  despues TEXT,
  visto TINYINT(1) DEFAULT 0,
  fecha DATETIME DEFAULT CURRENT_TIMESTAMP,
  KEY k_cli (cliente_id, visto),
  CONSTRAINT fk_camb_cli FOREIGN KEY (cliente_id) REFERENCES clientes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS eventos (
  id INT AUTO_INCREMENT PRIMARY KEY,
  cliente_id INT DEFAULT NULL,
  tipo VARCHAR(40) NOT NULL,
  mensaje TEXT,
  fecha DATETIME DEFAULT CURRENT_TIMESTAMP,
  KEY k_fecha (fecha)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
