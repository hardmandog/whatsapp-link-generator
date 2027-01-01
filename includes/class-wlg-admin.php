<?php
/**
 * Menus, configuracion, estadisticas, exportacion y borrado.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class WLG_Admin {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( WLG_Install::class, 'maybe_upgrade' ) );
		add_action( 'admin_notices', array( __CLASS__, 'avisos' ) );
		add_action( 'admin_post_wlg_export_csv', array( __CLASS__, 'export_csv' ) );
		add_action( 'admin_post_wlg_export_eventos', array( __CLASS__, 'export_eventos' ) );
		add_action( 'admin_post_wlg_delete_page_stats', array( __CLASS__, 'delete_page_stats' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( WLG_PLUGIN_FILE ), array( __CLASS__, 'action_links' ) );
	}

	public static function menu() {
		add_menu_page( 'WhatsApp Link Generator', 'WhatsApp Link', 'manage_options', 'whatsapp-link-generator', array( __CLASS__, 'settings_page' ), 'dashicons-whatsapp', 25 );
		add_submenu_page( 'whatsapp-link-generator', 'Configuracion', 'Configuracion', 'manage_options', 'whatsapp-link-generator', array( __CLASS__, 'settings_page' ) );
		add_submenu_page( 'whatsapp-link-generator', 'Estadisticas', 'Estadisticas', 'manage_options', 'whatsapp-link-stats', array( __CLASS__, 'stats_page' ) );
		add_submenu_page( 'whatsapp-link-generator', 'Instrucciones', 'Instrucciones', 'manage_options', 'wlg-help', array( __CLASS__, 'help_page' ) );
	}

	public static function action_links( $links ) {
		$extra = '<a href="' . esc_url( admin_url( 'admin.php?page=whatsapp-link-generator' ) ) . '">Configuracion</a>';
		array_unshift( $links, $extra );
		return $links;
	}

	// ─── Avisos ────────────────────────────────────────────────────────────────

	public static function avisos() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$error = get_option( 'wlg_migration_error' );
		if ( $error ) {
			echo '<div class="notice notice-error"><p><strong>WhatsApp Link:</strong> ' . esc_html( $error ) . '</p></div>';
		}

		$aviso_numero = WLG_Settings::validate_number( WLG_Settings::number() );
		if ( $aviso_numero ) {
			$url = admin_url( 'admin.php?page=whatsapp-link-generator' );
			echo '<div class="notice notice-warning"><p><strong>WhatsApp Link:</strong> ' . esc_html( $aviso_numero )
				. ' <a href="' . esc_url( $url ) . '">Revisar configuracion</a></p></div>';
		}
	}

	// ─── Configuracion ─────────────────────────────────────────────────────────

	public static function settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'No autorizado' );
		}

		$guardado = false;
		if ( isset( $_POST['wlg_submit'] ) ) {
			check_admin_referer( 'whatsapp_link_generator_settings' );

			$numero_crudo = isset( $_POST['whatsapp_number'] ) ? wp_unslash( $_POST['whatsapp_number'] ) : '';
			$numero       = WLG_Settings::normalize_number( $numero_crudo );
			update_option( 'whatsapp_number', $numero );
			update_option( 'whatsapp_message', sanitize_textarea_field( wp_unslash( $_POST['whatsapp_message'] ) ) );

			$campos = array();
			foreach ( array_keys( WLG_Settings::defaults() ) as $clave ) {
				if ( is_int( WLG_Settings::defaults()[ $clave ] ) ) {
					$campos[ $clave ] = isset( $_POST[ $clave ] ) ? 1 : 0;
					if ( $clave === 'rate_limit_min' ) {
						$campos[ $clave ] = isset( $_POST[ $clave ] ) ? (int) $_POST[ $clave ] : 30;
					}
				} else {
					$campos[ $clave ] = isset( $_POST[ $clave ] ) ? wp_unslash( $_POST[ $clave ] ) : '';
				}
			}
			WLG_Settings::save( $campos );
			$guardado = true;
		}

		$numero  = WLG_Settings::number();
		$mensaje = WLG_Settings::message();
		$cfg     = WLG_Settings::all();
		$aviso   = WLG_Settings::validate_number( $numero );
		?>
		<div class="wrap">
			<h1>Configuracion de WhatsApp Link Generator</h1>

			<?php if ( $guardado ) : ?>
				<div class="notice notice-success is-dismissible"><p>Configuracion guardada.</p></div>
			<?php endif; ?>

			<form method="POST">
				<?php wp_nonce_field( 'whatsapp_link_generator_settings' ); ?>

				<h2 class="title">Numero y mensaje</h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="whatsapp_number">Numero de WhatsApp</label></th>
						<td>
							<input name="whatsapp_number" id="whatsapp_number" value="<?php echo esc_attr( $numero ); ?>" class="regular-text" placeholder="51900000000">
							<p class="description">
								Con codigo de pais y sin espacios ni signos. Peru es 51, asi que 900 000 000 se escribe <code>51900000000</code>.
								Se limpia automaticamente al guardar.
							</p>
							<?php if ( $aviso ) : ?>
								<p style="color:#b32d2e;margin:6px 0 0"><strong><?php echo esc_html( $aviso ); ?></strong></p>
							<?php else : ?>
								<p style="color:#1a7f37;margin:6px 0 0">Enlace de prueba:
									<a href="https://wa.me/<?php echo esc_attr( $numero ); ?>" target="_blank" rel="noopener">wa.me/<?php echo esc_html( $numero ); ?></a>
								</p>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="whatsapp_message">Mensaje inicial</label></th>
						<td>
							<textarea name="whatsapp_message" id="whatsapp_message" rows="3" class="large-text"><?php echo esc_textarea( $mensaje ); ?></textarea>
							<p class="description">El titulo de la pagina se agrega despues, en negrita.</p>
						</td>
					</tr>
					<tr>
						<th scope="row">Datos en el mensaje</th>
						<td>
							<label><input type="checkbox" name="incluir_url" value="1" <?php checked( $cfg['incluir_url'] ); ?>> Incluir el enlace de la pagina</label><br>
							<label><input type="checkbox" name="incluir_sku" value="1" <?php checked( $cfg['incluir_sku'] ); ?>> Incluir el SKU (productos de WooCommerce)</label><br>
							<label><input type="checkbox" name="incluir_precio" value="1" <?php checked( $cfg['incluir_precio'] ); ?>> Incluir el precio (productos de WooCommerce)</label>
							<p class="description">Sin el enlace tienes que adivinar de que pagina vino cada consulta.</p>
						</td>
					</tr>
				</table>

				<h2 class="title">Calidad del dato</h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row">Filtros</th>
						<td>
							<label><input type="checkbox" name="bloquear_bots" value="1" <?php checked( $cfg['bloquear_bots'] ); ?>> No contar bots ni previsualizaciones de redes sociales</label><br>
							<label><input type="checkbox" name="excluir_admins" value="1" <?php checked( $cfg['excluir_admins'] ); ?>> No contar clics de usuarios que pueden editar el sitio</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="rate_limit_min">Ventana anti repeticion</label></th>
						<td>
							<input type="number" name="rate_limit_min" id="rate_limit_min" min="0" max="1440" value="<?php echo esc_attr( $cfg['rate_limit_min'] ); ?>" class="small-text"> minutos
							<p class="description">Un mismo visitante no vuelve a sumar en esa pagina durante este tiempo. 0 desactiva el filtro.</p>
						</td>
					</tr>
				</table>

				<h2 class="title">Conversiones en Analytics y Meta</h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row">Enviar evento</th>
						<td>
							<label><input type="checkbox" name="ga4" value="1" <?php checked( $cfg['ga4'] ); ?>> Google Analytics 4 (si gtag esta presente)</label><br>
							<label><input type="checkbox" name="meta_pixel" value="1" <?php checked( $cfg['meta_pixel'] ); ?>> Pixel de Meta (si fbq esta presente)</label>
							<p class="description">Tambien se envia siempre un evento <code>wlg_whatsapp_click</code> al dataLayer para Google Tag Manager.</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="evento_ga4">Nombre del evento GA4</label></th>
						<td><input name="evento_ga4" id="evento_ga4" value="<?php echo esc_attr( $cfg['evento_ga4'] ); ?>" class="regular-text"></td>
					</tr>
					<tr>
						<th scope="row"><label for="evento_pixel">Nombre del evento del Pixel</label></th>
						<td><input name="evento_pixel" id="evento_pixel" value="<?php echo esc_attr( $cfg['evento_pixel'] ); ?>" class="regular-text"></td>
					</tr>
				</table>

				<h2 class="title">Boton</h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="boton_texto">Texto del boton</label></th>
						<td><input name="boton_texto" id="boton_texto" value="<?php echo esc_attr( $cfg['boton_texto'] ); ?>" class="regular-text"></td>
					</tr>
					<tr>
						<th scope="row">Comportamiento</th>
						<td>
							<label><input type="checkbox" name="nueva_pestana" value="1" <?php checked( $cfg['nueva_pestana'] ); ?>> Abrir WhatsApp en una pestana nueva</label>
							<p class="description">Recomendado: el visitante no pierde la pagina que estaba viendo. Aplica al boton, al flotante y al de WooCommerce.</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="boton_color">Color</label></th>
						<td><input type="color" name="boton_color" id="boton_color" value="<?php echo esc_attr( $cfg['boton_color'] ); ?>"></td>
					</tr>
					<tr>
						<th scope="row">Boton flotante</th>
						<td>
							<label><input type="checkbox" name="flotante" value="1" <?php checked( $cfg['flotante'] ); ?>> Mostrar boton fijo en la esquina inferior derecha</label><br>
							<input name="flotante_texto" value="<?php echo esc_attr( $cfg['flotante_texto'] ); ?>" class="regular-text" style="margin-top:6px">
						</td>
					</tr>
					<?php if ( class_exists( 'WooCommerce' ) ) : ?>
					<tr>
						<th scope="row">WooCommerce</th>
						<td>
							<label><input type="checkbox" name="woo_auto" value="1" <?php checked( $cfg['woo_auto'] ); ?>> Insertar el boton automaticamente en la ficha de producto</label><br>
							<select name="woo_posicion" style="margin-top:6px">
								<option value="antes_carrito" <?php selected( $cfg['woo_posicion'], 'antes_carrito' ); ?>>Antes del boton de anadir al carrito</option>
								<option value="despues_carrito" <?php selected( $cfg['woo_posicion'], 'despues_carrito' ); ?>>Despues del boton de anadir al carrito</option>
								<option value="despues_resumen" <?php selected( $cfg['woo_posicion'], 'despues_resumen' ); ?>>Al final del resumen del producto</option>
							</select>
						</td>
					</tr>
					<?php endif; ?>
				</table>

				<p><input type="submit" name="wlg_submit" class="button-primary" value="Guardar cambios"></p>
			</form>
		</div>
		<?php
	}

	// ─── Estadisticas ──────────────────────────────────────────────────────────

	public static function stats_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'No autorizado' );
		}
		global $wpdb;
		$table    = WLG_Install::table();
		$base_url = admin_url( 'admin.php?page=whatsapp-link-stats' );

		$date_from = self::fecha_get( 'date_from' );
		$date_to   = self::fecha_get( 'date_to' );
		$has_filter = ( $date_from !== '' || $date_to !== '' );

		list( $where, $where_args ) = self::where_fechas( $date_from, $date_to );

		$orden = ( isset( $_GET['orden'] ) && $_GET['orden'] === 'reciente' ) ? 'reciente' : 'total';
		$order_sql = $orden === 'reciente' ? 'ultimo_click DESC' : 'total_clicks DESC';

		$per_page     = 20;
		$current_page = max( 1, (int) ( isset( $_GET['paged'] ) ? $_GET['paged'] : 1 ) );

		$count_sql  = "SELECT COUNT(DISTINCT post_id) FROM $table $where";
		$total_rows = (int) ( $where_args
			? $wpdb->get_var( $wpdb->prepare( $count_sql, $where_args ) )
			: $wpdb->get_var( $count_sql ) );

		$total_pages  = max( 1, (int) ceil( $total_rows / $per_page ) );
		$current_page = min( $current_page, $total_pages );
		$offset       = ( $current_page - 1 ) * $per_page;

		// Ambas fechas con el reloj del sitio (Lima): CURDATE() usaba el del
		// servidor de base de datos y "Hoy" y "30 dias" no cuadraban.
		$hoy     = current_time( 'Y-m-d' );
		$hace_30 = wp_date( 'Y-m-d', time() - 30 * DAY_IN_SECONDS );

		$select_extra = $has_filter ? '' :
			", SUM(CASE WHEN click_date >= %s THEN click_count ELSE 0 END) AS clicks_30d,
			   SUM(CASE WHEN click_date = %s THEN click_count ELSE 0 END) AS clicks_today";

		$sql = "SELECT post_id,
		               MAX(page_title) AS page_title,
		               SUM(click_count) AS total_clicks
		               $select_extra,
		               MIN(click_date) AS primer_click,
		               MAX(click_date) AS ultimo_click
		        FROM $table
		        $where
		        GROUP BY post_id
		        ORDER BY $order_sql
		        LIMIT %d OFFSET %d";

		$args = $has_filter
			? array_merge( $where_args, array( $per_page, $offset ) )
			: array_merge( array( $hace_30, $hoy ), $where_args, array( $per_page, $offset ) );

		$filas = $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A );

		$clics_hoy = (int) $wpdb->get_var( $wpdb->prepare( "SELECT SUM(click_count) FROM $table WHERE click_date = %s", $hoy ) );

		// Desglose por origen del trafico.
		$fuente_sql  = "SELECT source, SUM(click_count) AS total FROM $table $where GROUP BY source ORDER BY total DESC";
		$por_fuente  = $where_args ? $wpdb->get_results( $wpdb->prepare( $fuente_sql, $where_args ), ARRAY_A ) : $wpdb->get_results( $fuente_sql, ARRAY_A );
		$total_clics = 0;
		foreach ( $por_fuente as $f ) {
			$total_clics += (int) $f['total'];
		}

		$num_cols = $has_filter ? 5 : 7;
		$reporte  = get_option( 'wlg_migration_report' );
		?>
		<div class="wrap">
			<h1>Estadisticas de WhatsApp</h1>

			<?php if ( isset( $_GET['deleted'] ) ) : ?>
				<div class="notice notice-success is-dismissible"><p>Historial eliminado correctamente.</p></div>
			<?php endif; ?>

			<?php if ( is_array( $reporte ) && ! empty( $reporte['fecha'] ) ) : ?>
				<div class="notice notice-info is-dismissible">
					<p><strong>Migracion al nuevo formato completada</strong> (<?php echo esc_html( $reporte['fecha'] ); ?>):
					<?php echo (int) $reporte['clics']; ?> clics conservados,
					<?php echo (int) $reporte['migradas']; ?> paginas reconocidas,
					<?php echo (int) $reporte['huerfanas']; ?> titulos sin pagina actual.
					<?php if ( ! empty( $reporte['backup'] ) ) : ?>
						Respaldo previo: <code><?php echo esc_html( basename( $reporte['backup'] ) ); ?></code> en la carpeta de subidas.
					<?php endif; ?>
					</p>
				</div>
			<?php endif; ?>

			<div style="display:flex;gap:12px;flex-wrap:wrap;margin:16px 0">
				<div style="background:#fff;border-left:4px solid #25D366;padding:10px 16px;border-radius:2px;box-shadow:0 1px 3px rgba(0,0,0,.1)">
					Clics hoy: <strong style="font-size:1.4em;color:#25D366"><?php echo (int) $clics_hoy; ?></strong>
				</div>
				<?php foreach ( $por_fuente as $f ) :
					$pct = $total_clics > 0 ? round( ( (int) $f['total'] ) * 100 / $total_clics ) : 0; ?>
					<div style="background:#fff;border-left:4px solid #7e8993;padding:10px 16px;border-radius:2px;box-shadow:0 1px 3px rgba(0,0,0,.1)">
						<?php echo esc_html( self::etiqueta_fuente( $f['source'] ) ); ?>:
						<strong><?php echo (int) $f['total']; ?></strong>
						<span style="color:#666">(<?php echo (int) $pct; ?>%)</span>
					</div>
				<?php endforeach; ?>
			</div>

			<form method="GET" style="margin:16px 0;display:flex;align-items:center;gap:12px;flex-wrap:wrap">
				<input type="hidden" name="page" value="whatsapp-link-stats">
				<label>Desde: <input type="date" name="date_from" value="<?php echo esc_attr( $date_from ); ?>"></label>
				<label>Hasta: <input type="date" name="date_to" value="<?php echo esc_attr( $date_to ); ?>"></label>
				<label>Orden:
					<select name="orden">
						<option value="total" <?php selected( $orden, 'total' ); ?>>Mas clics</option>
						<option value="reciente" <?php selected( $orden, 'reciente' ); ?>>Clic mas reciente</option>
					</select>
				</label>
				<button type="submit" class="button">Filtrar</button>
				<?php if ( $has_filter ) : ?>
					<a href="<?php echo esc_url( $base_url ); ?>" class="button">Limpiar</a>
				<?php endif; ?>
				<a href="<?php
					$csv_args = array( 'action' => 'wlg_export_csv', '_wpnonce' => wp_create_nonce( 'wlg_export_csv' ) );
					if ( $date_from ) $csv_args['date_from'] = $date_from;
					if ( $date_to )   $csv_args['date_to']   = $date_to;
					echo esc_url( add_query_arg( $csv_args, admin_url( 'admin-post.php' ) ) );
				?>" class="button button-secondary" style="margin-left:auto">Exportar CSV</a>
			</form>

			<table class="widefat striped">
				<thead>
					<tr>
						<th>Pagina</th>
						<th><?php echo $has_filter ? 'Clics (rango)' : 'Total clics'; ?></th>
						<?php if ( ! $has_filter ) : ?>
							<th>Ultimos 30 dias</th>
							<th>Hoy</th>
						<?php endif; ?>
						<th>Primer clic</th>
						<th>Ultimo clic</th>
						<th>Accion</th>
					</tr>
				</thead>
				<tbody>
				<?php if ( empty( $filas ) ) : ?>
					<tr><td colspan="<?php echo (int) $num_cols; ?>">Sin datos para mostrar.</td></tr>
				<?php else : foreach ( $filas as $row ) :
					$post_id   = (int) $row['post_id'];
					$hoy_activo = ( ! $has_filter && (int) $row['clicks_today'] > 0 );
					$huerfana  = ( $post_id <= 0 );
					?>
					<tr<?php echo $hoy_activo ? ' style="background:#f0fff4"' : ''; ?>>
						<td>
							<?php if ( $huerfana ) : ?>
								<?php echo esc_html( $row['page_title'] ); ?>
								<span style="color:#b32d2e;font-size:.9em"> (pagina eliminada o renombrada antes de la migracion)</span>
							<?php else :
								// El titulo guardado es una foto del momento del clic;
								// el que vale es como se llama la pagina ahora.
								$titulo = get_the_title( $post_id );
								if ( $titulo === '' ) {
									$titulo = $row['page_title'];
								}
								?>
								<a href="<?php echo esc_url( get_edit_post_link( $post_id ) ); ?>"><?php echo esc_html( $titulo ); ?></a>
								<a href="<?php echo esc_url( get_permalink( $post_id ) ); ?>" target="_blank" rel="noopener" style="text-decoration:none" title="Ver pagina">&#8599;</a>
							<?php endif; ?>
						</td>
						<td><strong><?php echo (int) $row['total_clicks']; ?></strong></td>
						<?php if ( ! $has_filter ) : ?>
							<td><?php echo (int) $row['clicks_30d']; ?></td>
							<td><?php echo $hoy_activo
								? '<strong style="color:#25D366">' . (int) $row['clicks_today'] . '</strong>'
								: '0'; ?></td>
						<?php endif; ?>
						<td><?php echo esc_html( $row['primer_click'] ); ?></td>
						<td><?php echo esc_html( $row['ultimo_click'] ); ?></td>
						<td>
							<form method="POST" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
							      onsubmit="return confirm('Borrar todo el historial de esta pagina? No se puede deshacer.')">
								<?php wp_nonce_field( 'wlg_delete_page_' . $post_id ); ?>
								<input type="hidden" name="action" value="wlg_delete_page_stats">
								<input type="hidden" name="post_id" value="<?php echo (int) $post_id; ?>">
								<button type="submit" class="button button-small" style="color:#a00">Borrar</button>
							</form>
						</td>
					</tr>
				<?php endforeach; endif; ?>
				</tbody>
			</table>

			<?php if ( $total_pages > 1 ) : ?>
			<div style="margin-top:16px;display:flex;gap:6px;align-items:center;flex-wrap:wrap">
				<?php for ( $i = 1; $i <= $total_pages; $i++ ) :
					$pg_url = add_query_arg( array( 'paged' => $i, 'date_from' => $date_from, 'date_to' => $date_to, 'orden' => $orden ), $base_url );
					$activo = ( $i === $current_page ); ?>
					<a href="<?php echo esc_url( $pg_url ); ?>"
					   style="padding:4px 10px;border:1px solid #ccc;border-radius:3px;text-decoration:none;<?php echo $activo ? 'background:#25D366;color:#fff;border-color:#25D366' : 'background:#fff;color:#333'; ?>">
						<?php echo (int) $i; ?>
					</a>
				<?php endfor; ?>
				<span style="color:#666;margin-left:6px">Pagina <?php echo (int) $current_page; ?> de <?php echo (int) $total_pages; ?> (<?php echo (int) $total_rows; ?> paginas)</span>
			</div>
			<?php endif; ?>

			<?php self::eventos_resumen(); ?>
		</div>
		<?php
	}

	/** Ultimos 30 dias del registro detallado: pais, entrada, campana y boton. */
	private static function eventos_resumen() {
		global $wpdb;
		$tabla = WLG_Install::table_eventos();
		if ( $wpdb->get_var( "SHOW TABLES LIKE '$tabla'" ) !== $tabla ) {
			return;
		}
		$desde = gmdate( 'Y-m-d 00:00:00', current_time( 'timestamp' ) - 29 * DAY_IN_SECONDS );
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $tabla WHERE creado >= %s", $desde ) );

		$bloques = array(
			'pais'    => 'Pais',
			'entrada' => 'Pagina de entrada',
			'campana' => 'Campana',
			'boton'   => 'Boton',
		);
		$export = wp_nonce_url( admin_url( 'admin-post.php?action=wlg_export_eventos' ), 'wlg_export_eventos' );
		?>
		<h2 style="margin-top:32px">Detalle de los ultimos 30 dias</h2>
		<p style="color:#555">Registro por clic, desde la version 4.2. Total: <strong><?php echo (int) $total; ?></strong>.
			El pais sale de la zona horaria del dispositivo; no se guarda la IP.
			<a href="<?php echo esc_url( $export ); ?>" class="button button-small" style="margin-left:8px">Exportar eventos (CSV)</a></p>
		<?php if ( $total === 0 ) : ?>
			<p>Aun no hay eventos. Aparecen con el siguiente clic.</p>
			<?php return; ?>
		<?php endif; ?>
		<div style="display:flex;gap:16px;flex-wrap:wrap">
		<?php foreach ( $bloques as $col => $titulo ) :
			// $col sale de la lista fija de arriba, nunca del usuario.
			$filas = $wpdb->get_results( $wpdb->prepare(
				"SELECT $col AS clave, COUNT(*) AS clics FROM $tabla WHERE creado >= %s GROUP BY $col ORDER BY clics DESC LIMIT 8",
				$desde
			), ARRAY_A ); ?>
			<table class="widefat striped" style="width:auto;min-width:240px">
				<thead><tr><th><?php echo esc_html( $titulo ); ?></th><th>Clics</th></tr></thead>
				<tbody>
				<?php foreach ( $filas as $f ) : ?>
					<tr><td><?php echo esc_html( $f['clave'] !== '' ? $f['clave'] : '(sin dato)' ); ?></td><td><?php echo (int) $f['clics']; ?></td></tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endforeach; ?>
		</div>
		<?php
	}

	public static function etiqueta_fuente( $slug ) {
		$mapa = array(
			'organico'    => 'SEO organico',
			'ads-google'  => 'Google Ads',
			'ads-meta'    => 'Meta Ads',
			'social'      => 'Redes sociales',
			'referral'    => 'Otros sitios',
			'directo'     => 'Directo',
			'email'       => 'Email',
			'desconocido' => 'Sin origen',
		);
		return isset( $mapa[ $slug ] ) ? $mapa[ $slug ] : $slug;
	}

	private static function fecha_get( $clave ) {
		$valor = isset( $_GET[ $clave ] ) ? sanitize_text_field( wp_unslash( $_GET[ $clave ] ) ) : '';
		if ( $valor !== '' && ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $valor ) ) {
			return '';
		}
		return $valor;
	}

	private static function where_fechas( $from, $to ) {
		$partes = array();
		$args   = array();
		if ( $from ) {
			$partes[] = 'click_date >= %s';
			$args[]   = $from;
		}
		if ( $to ) {
			$partes[] = 'click_date <= %s';
			$args[]   = $to;
		}
		$where = $partes ? 'WHERE ' . implode( ' AND ', $partes ) : '';
		return array( $where, $args );
	}

	// ─── Exportar ──────────────────────────────────────────────────────────────

	/**
	 * Escribe una fila neutralizando formulas: la campana y la pagina de
	 * entrada vienen del visitante, y un valor como =HYPERLINK(...) se
	 * ejecutaria al abrir el archivo en Excel.
	 */
	private static function fila_csv( $out, array $fila ) {
		foreach ( $fila as &$celda ) {
			if ( is_string( $celda ) && $celda !== '' && ! is_numeric( $celda ) && strpos( "=+-@\t\r", $celda[0] ) !== false ) {
				$celda = "'" . $celda;
			}
		}
		unset( $celda );
		fputcsv( $out, $fila );
	}

	public static function export_csv() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'No autorizado' );
		}
		check_admin_referer( 'wlg_export_csv' );

		global $wpdb;
		$table = WLG_Install::table();

		$from = self::fecha_get( 'date_from' );
		$to   = self::fecha_get( 'date_to' );
		list( $where, $args ) = self::where_fechas( $from, $to );

		$sql = "SELECT post_id, MAX(page_title) AS page_title, source, device,
		               SUM(click_count) AS total_clicks,
		               MIN(click_date) AS primer_click, MAX(click_date) AS ultimo_click
		        FROM $table $where
		        GROUP BY post_id, source, device
		        ORDER BY total_clicks DESC";
		$rows = $args ? $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A ) : $wpdb->get_results( $sql, ARRAY_A );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="wlg-estadisticas-' . current_time( 'Y-m-d' ) . '.csv"' );

		echo "\xEF\xBB\xBF"; // BOM para que Excel respete los acentos
		$out = fopen( 'php://output', 'w' );
		fputcsv( $out, array( 'ID', 'Pagina', 'URL', 'Origen', 'Dispositivo', 'Clics', 'Primer clic', 'Ultimo clic' ) );
		foreach ( $rows as $r ) {
			$post_id = (int) $r['post_id'];
			$titulo  = $post_id > 0 ? get_the_title( $post_id ) : '';
			if ( $titulo === '' ) {
				$titulo = $r['page_title'];
			}
			self::fila_csv( $out, array(
				$post_id > 0 ? $post_id : '',
				$titulo,
				$post_id > 0 ? get_permalink( $post_id ) : '',
				self::etiqueta_fuente( $r['source'] ),
				$r['device'],
				$r['total_clicks'],
				$r['primer_click'],
				$r['ultimo_click'],
			) );
		}
		fclose( $out );
		exit;
	}

	public static function export_eventos() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'No autorizado' );
		}
		check_admin_referer( 'wlg_export_eventos' );

		global $wpdb;
		$tabla = WLG_Install::table_eventos();
		$rows  = $wpdb->get_results( "SELECT * FROM $tabla ORDER BY creado DESC", ARRAY_A );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="wlg-eventos-' . current_time( 'Y-m-d' ) . '.csv"' );

		echo "\xEF\xBB\xBF"; // BOM para que Excel respete los acentos
		$out = fopen( 'php://output', 'w' );
		fputcsv( $out, array( 'Fecha', 'ID pagina', 'Pagina', 'Origen', 'Dispositivo', 'Pais', 'Zona horaria', 'Idioma', 'Entrada', 'Campana', 'Boton', 'Visitante nuevo' ) );
		foreach ( (array) $rows as $r ) {
			$nuevo = (int) $r['nuevo'] === 1 ? 'si' : ( (int) $r['nuevo'] === 0 ? 'no' : '' );
			self::fila_csv( $out, array(
				$r['creado'], $r['post_id'], (int) $r['post_id'] > 0 ? get_the_title( (int) $r['post_id'] ) : '',
				self::etiqueta_fuente( $r['fuente'] ), $r['dispositivo'], $r['pais'], $r['zona'],
				$r['idioma'], $r['entrada'], $r['campana'], $r['boton'], $nuevo,
			) );
		}
		fclose( $out );
		exit;
	}

	// ─── Borrar ────────────────────────────────────────────────────────────────

	public static function delete_page_stats() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'No autorizado' );
		}
		$post_id = isset( $_POST['post_id'] ) ? (int) $_POST['post_id'] : 0;
		if ( ! isset( $_POST['post_id'] ) || ! is_numeric( $_POST['post_id'] ) ) {
			wp_die( 'Pagina invalida.' );
		}
		check_admin_referer( 'wlg_delete_page_' . $post_id );

		global $wpdb;
		$wpdb->delete( WLG_Install::table(), array( 'post_id' => $post_id ), array( '%d' ) );
		// Tambien el detalle por clic: "borrar historial" debe borrarlo todo.
		$wpdb->delete( WLG_Install::table_eventos(), array( 'post_id' => $post_id ), array( '%d' ) );

		wp_safe_redirect( add_query_arg(
			array( 'page' => 'whatsapp-link-stats', 'deleted' => '1' ),
			admin_url( 'admin.php' )
		) );
		exit;
	}

	// ─── Ayuda ─────────────────────────────────────────────────────────────────

	public static function help_page() {
		$ejemplo = WLG_Tracker::link( (int) get_option( 'page_on_front' ) ?: 1 );
		?>
		<div class="wrap">
			<h1>Instrucciones de uso</h1>

			<h2>Boton listo para usar</h2>
			<p>Pega este shortcode donde quieras el boton. Es la forma recomendada:</p>
			<p><code>[whatsapp_boton]</code></p>
			<p>Admite ajustes por si necesitas variar uno concreto:</p>
			<p><code>[whatsapp_boton texto="Pedir cotizacion" color="#128C7E" ancho="completo"]</code></p>
			<p>Para que un boton concreto no abra pestana nueva, aunque en la configuracion este activado:</p>
			<p><code>[whatsapp_boton nueva_pestana="no"]</code></p>

			<h2>Solo la URL</h2>
			<p><code>[enlace_whatsapp]</code> devuelve unicamente la direccion, para pegarla en el boton de Elementor:</p>
			<p><code><?php echo esc_html( $ejemplo ); ?></code></p>
			<p>El numero al final es el ID de la pagina. Si copias esa URL a otra pagina, los clics se seguiran
			   contando a nombre de la pagina original. Para cada pagina usa su propio enlace, o mejor el shortcode del boton.</p>

			<h2>Los enlaces</h2>
			<p>El enlace no lleva ningun parametro pegado: el origen del visitante viaja en una cookie propia
			   del sitio, asi la direccion queda limpia y no se generan variantes de la misma URL.
			   Ademas todos los enlaces salen con <code>rel="nofollow"</code>, con cabecera
			   <code>noindex</code> y bloqueados en el robots.txt, para que Google no los rastree.</p>

			<h2>Que se registra</h2>
			<ul style="list-style:disc;margin-left:22px">
				<li>La pagina, por su ID: aunque le cambies el titulo, el historico no se parte.</li>
				<li>El origen del visitante: SEO organico, Meta Ads, Google Ads, redes, directo.</li>
				<li>Si el clic vino de movil o de escritorio.</li>
			</ul>

			<h2>Conversiones</h2>
			<p>En cada clic se envia el evento a Google Analytics 4 y al Pixel de Meta si estan instalados en el sitio,
			   y siempre un evento <code>wlg_whatsapp_click</code> al dataLayer para Google Tag Manager.
			   Configura los nombres en la pantalla de configuracion.</p>

			<h2>Enlaces antiguos</h2>
			<p>Los botones que ya tengas con <code>?wlg_click=1</code> siguen funcionando y contando. No hace falta cambiarlos,
			   aunque el formato nuevo evita que Google rastree una URL duplicada por cada pagina.</p>
		</div>
		<?php
	}
}
