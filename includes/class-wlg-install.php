<?php
/**
 * Instalacion, esquema de base de datos y migraciones.
 *
 * Esquema v4: el clic se asocia al post_id, no al titulo, para que renombrar
 * una pagina no parta el historico. Los titulos que ya no corresponden a
 * ninguna pagina reciben un id sintetico negativo (WordPress nunca usa
 * negativos) para conservar su historico sin colisionar en el indice unico.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class WLG_Install {

	const DB_VERSION = 4;

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'whatsapp_clicks';
	}

	/** Tabla de eventos: una fila por clic, con pais, entrada, campana y boton. */
	public static function table_eventos() {
		global $wpdb;
		return $wpdb->prefix . 'whatsapp_eventos';
	}

	/** Dias que se conservan los eventos antes de la limpieza automatica. */
	const RETENCION_DIAS = 365;

	/** Hook de activacion. */
	public static function activate() {
		self::create_table();
		self::crear_eventos();
		self::programar_limpieza();
		self::maybe_upgrade();
		if ( get_option( 'whatsapp_message', null ) === null ) {
			add_option( 'whatsapp_message', 'Hola, deseo una cotizacion sobre: ' );
		}
		// El endpoint /wlg-go/{id}/ necesita que se regeneren las reglas.
		WLG_Tracker::add_rewrite_rules();
		flush_rewrite_rules();
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( 'wlg_limpiar_eventos' );
		flush_rewrite_rules();
	}

	/**
	 * Crea la tabla de eventos si falta. Se llama tambien desde el primer clic
	 * tras una actualizacion, porque nadie entra al admin justo despues de que
	 * el auto-updater cambia los archivos.
	 */
	public static function crear_eventos() {
		global $wpdb;
		$table   = self::table_eventos();
		$collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE $table (
  id bigint(20) unsigned NOT NULL auto_increment,
  creado datetime NOT NULL,
  post_id bigint(20) NOT NULL default 0,
  fuente varchar(32) NOT NULL default 'desconocido',
  dispositivo varchar(16) NOT NULL default 'desconocido',
  pais char(2) NOT NULL default 'XX',
  zona varchar(64) NOT NULL default '',
  idioma varchar(16) NOT NULL default '',
  entrada varchar(191) NOT NULL default '',
  campana varchar(100) NOT NULL default '',
  boton varchar(48) NOT NULL default '',
  nuevo tinyint(1) unsigned NOT NULL default 2,
  PRIMARY KEY  (id),
  KEY idx_creado (creado),
  KEY idx_post (post_id),
  KEY idx_pais (pais)
) $collate;";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
		update_option( 'wlg_eventos_db', '1', true );
	}

	/** Garantiza la tabla de eventos con un solo get_option en el camino normal. */
	public static function asegurar_eventos() {
		if ( get_option( 'wlg_eventos_db' ) !== '1' ) {
			self::crear_eventos();
		}
	}

	public static function programar_limpieza() {
		if ( ! wp_next_scheduled( 'wlg_limpiar_eventos' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'wlg_limpiar_eventos' );
		}
	}

	/** Borra eventos mas viejos que la retencion. El contador diario no se toca. */
	public static function limpiar_eventos() {
		global $wpdb;
		$dias = (int) apply_filters( 'wlg_retencion_dias', self::RETENCION_DIAS );
		if ( $dias < 30 ) {
			$dias = 30;
		}
		$corte = gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) - $dias * DAY_IN_SECONDS );
		$tabla = self::table_eventos();
		$wpdb->query( $wpdb->prepare( "DELETE FROM $tabla WHERE creado < %s", $corte ) );
	}

	/**
	 * Crea la tabla si no existe. Formato pensado para dbDelta:
	 * dos espacios tras PRIMARY KEY, tipos en minusculas.
	 */
	public static function create_table() {
		global $wpdb;
		$table   = self::table();
		$collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE $table (
  id bigint(20) unsigned NOT NULL auto_increment,
  post_id bigint(20) NOT NULL default 0,
  page_title varchar(255) NOT NULL default '',
  click_date date NOT NULL,
  source varchar(32) NOT NULL default 'desconocido',
  device varchar(16) NOT NULL default 'desconocido',
  click_count int(11) unsigned NOT NULL default 1,
  PRIMARY KEY  (id),
  UNIQUE KEY unique_click (post_id,click_date,source,device),
  KEY idx_date (click_date),
  KEY idx_post (post_id)
) $collate;";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}

	/** Se ejecuta en cada carga de admin: migra si el esquema esta atrasado. */
	public static function maybe_upgrade() {
		self::asegurar_eventos();
		self::programar_limpieza();

		$installed = (int) get_option( 'wlg_db_version', 0 );
		if ( $installed >= self::DB_VERSION ) return;

		if ( ! self::table_exists() ) {
			self::create_table();
			update_option( 'wlg_db_version', self::DB_VERSION, false );
			return;
		}

		if ( self::has_column( 'post_id' ) ) {
			// Ya tiene el esquema nuevo (instalacion limpia).
			update_option( 'wlg_db_version', self::DB_VERSION, false );
			return;
		}

		$result = self::migrate_to_v4();
		if ( is_wp_error( $result ) ) {
			// No marcamos la version: se reintenta en la proxima carga.
			update_option( 'wlg_migration_error', $result->get_error_message(), false );
			return;
		}

		delete_option( 'wlg_migration_error' );
		update_option( 'wlg_migration_report', $result, false );
		update_option( 'wlg_db_version', self::DB_VERSION, false );
	}

	public static function has_column( $column ) {
		global $wpdb;
		$table = self::table();
		if ( ! self::table_exists() ) return false;
		$cols = $wpdb->get_results( "DESCRIBE $table", ARRAY_A );
		foreach ( (array) $cols as $col ) {
			if ( isset( $col['Field'] ) && $col['Field'] === $column ) return true;
		}
		return false;
	}

	public static function table_exists() {
		global $wpdb;
		$table = self::table();
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
	}

	/**
	 * Migracion v3 -> v4. Conserva todos los clics.
	 * Antes de tocar nada vuelca un CSV de respaldo en uploads/.
	 */
	public static function migrate_to_v4() {
		global $wpdb;
		$table = self::table();

		$rows        = $wpdb->get_results( "SELECT id, page_title, click_date, click_count FROM $table", ARRAY_A );
		$total_antes = 0;
		foreach ( $rows as $r ) {
			$total_antes += (int) $r['click_count'];
		}

		$backup = self::write_backup_csv( $rows );

		// 1. Columnas nuevas.
		$wpdb->query( "ALTER TABLE $table ADD COLUMN post_id bigint(20) NOT NULL DEFAULT 0" );
		$wpdb->query( "ALTER TABLE $table ADD COLUMN source varchar(32) NOT NULL DEFAULT 'desconocido'" );
		$wpdb->query( "ALTER TABLE $table ADD COLUMN device varchar(16) NOT NULL DEFAULT 'desconocido'" );

		foreach ( array( 'post_id', 'source', 'device' ) as $needed ) {
			if ( ! self::has_column( $needed ) ) {
				return new WP_Error( 'wlg_alter_failed', "No se pudo anadir la columna $needed. Respaldo en: $backup" );
			}
		}

		// 2. Resolver cada titulo distinto a un post real.
		$titles  = $wpdb->get_col( "SELECT DISTINCT page_title FROM $table" );
		$orphans = get_option( 'wlg_orphan_map', array() );
		if ( ! is_array( $orphans ) ) {
			$orphans = array();
		}
		$next_neg  = empty( $orphans ) ? -1 : min( $orphans ) - 1;
		$migradas  = 0;
		$huerfanas = 0;

		foreach ( $titles as $title ) {
			$post_id = self::resolve_title( $title );
			if ( ! $post_id ) {
				if ( isset( $orphans[ $title ] ) ) {
					$post_id = (int) $orphans[ $title ];
				} else {
					$post_id           = $next_neg;
					$orphans[ $title ] = $next_neg;
					$next_neg--;
				}
				$huerfanas++;
			} else {
				$migradas++;
			}
			$wpdb->query( $wpdb->prepare(
				"UPDATE $table SET post_id = %d WHERE page_title = %s",
				$post_id,
				$title
			) );
		}
		update_option( 'wlg_orphan_map', $orphans, false );

		// 3. Consolidar filas que ahora comparten clave (titulos distintos del mismo post).
		$consolidadas = self::consolidate_duplicates();

		// 4. Reconstruir indices.
		$wpdb->query( "DROP INDEX unique_click ON $table" );
		$wpdb->query( "CREATE UNIQUE INDEX unique_click ON $table (post_id,click_date,source,device)" );
		$wpdb->query( "CREATE INDEX idx_date ON $table (click_date)" );
		$wpdb->query( "CREATE INDEX idx_post ON $table (post_id)" );

		// 5. Verificacion: ni un clic perdido.
		$total_despues = (int) $wpdb->get_var( "SELECT SUM(click_count) FROM $table" );
		if ( $total_despues !== $total_antes ) {
			return new WP_Error(
				'wlg_count_mismatch',
				"La migracion no cuadra: antes $total_antes clics, despues $total_despues. Respaldo intacto en: $backup"
			);
		}

		return array(
			'migradas'     => $migradas,
			'huerfanas'    => $huerfanas,
			'consolidadas' => $consolidadas,
			'clics'        => $total_antes,
			'backup'       => $backup,
			'fecha'        => current_time( 'mysql' ),
		);
	}

	/** Suma y colapsa filas que quedaron con la misma clave unica nueva. */
	private static function consolidate_duplicates() {
		global $wpdb;
		$table = self::table();
		$dupes = $wpdb->get_results(
			"SELECT post_id, click_date, source, device, SUM(click_count) AS total, COUNT(*) AS n
			 FROM $table GROUP BY post_id, click_date, source, device HAVING COUNT(*) > 1",
			ARRAY_A
		);
		$count = 0;
		foreach ( $dupes as $d ) {
			$ids = $wpdb->get_col( $wpdb->prepare(
				"SELECT id FROM $table WHERE post_id = %d AND click_date = %s AND source = %s AND device = %s ORDER BY id ASC",
				$d['post_id'],
				$d['click_date'],
				$d['source'],
				$d['device']
			) );
			$keep = array_shift( $ids );
			$wpdb->query( $wpdb->prepare( "UPDATE $table SET click_count = %d WHERE id = %d", (int) $d['total'], $keep ) );
			foreach ( $ids as $drop ) {
				$wpdb->query( $wpdb->prepare( "DELETE FROM $table WHERE id = %d", $drop ) );
				$count++;
			}
		}
		return $count;
	}

	/** Busca un post publicado cuyo titulo coincida exactamente. */
	public static function resolve_title( $title ) {
		global $wpdb;

		$id = $wpdb->get_var( $wpdb->prepare(
			"SELECT ID FROM {$wpdb->posts}
			 WHERE post_title = %s
			   AND post_type IN ('post','page','product')
			   AND post_status = 'publish'
			 ORDER BY ID ASC LIMIT 1",
			$title
		) );
		if ( $id ) {
			return (int) $id;
		}

		// Segundo intento: cualquier estado util (borrador, privado, programado).
		$id = $wpdb->get_var( $wpdb->prepare(
			"SELECT ID FROM {$wpdb->posts}
			 WHERE post_title = %s
			   AND post_status NOT IN ('trash','auto-draft','inherit')
			   AND post_type NOT IN ('revision','attachment')
			 ORDER BY ID ASC LIMIT 1",
			$title
		) );
		return $id ? (int) $id : 0;
	}

	/** Respaldo plano de la tabla v3 antes de migrar. */
	private static function write_backup_csv( $rows ) {
		if ( empty( $rows ) ) {
			return '';
		}
		$up = wp_upload_dir();
		if ( ! empty( $up['error'] ) ) {
			return '';
		}
		$file = trailingslashit( $up['basedir'] ) . 'wlg-backup-v3-' . current_time( 'Y-m-d-His' ) . '.csv';
		$fh   = @fopen( $file, 'w' );
		if ( ! $fh ) {
			return '';
		}
		fwrite( $fh, "\xEF\xBB\xBF" );
		fputcsv( $fh, array( 'id', 'page_title', 'click_date', 'click_count' ) );
		foreach ( $rows as $r ) {
			fputcsv( $fh, array( $r['id'], $r['page_title'], $r['click_date'], $r['click_count'] ) );
		}
		fclose( $fh );
		return $file;
	}
}
