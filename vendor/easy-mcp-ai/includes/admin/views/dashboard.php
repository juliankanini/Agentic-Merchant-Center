<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function easy_mcp_ai_view_dashboard( $endpoint_url, $token_count, $tool_count, $tool_groups, $client_guides, $oauth_client_count = 0 ) {
	$tokens_url  = esc_url( admin_url( 'admin.php?page=easy-mcp-ai-tokens' ) );
	$oauth_url   = esc_url( admin_url( 'admin.php?page=easy-mcp-ai-oauth' ) );
	$tokens_link = '<a href="' . $tokens_url . '">' . esc_html__( 'API Tokens', 'easy-mcp-ai' ) . '</a>';
?>
<div class="wrap wp-mcp-admin">
	<h1><?php esc_html_e( 'Easy MCP AI for WP Dashboard', 'easy-mcp-ai' ); ?></h1>

	<div class="wp-mcp-dashboard-grid">

		<!-- Quick Start Guides (collapsible) -->
		<div class="wp-mcp-card">
			<h2><?php esc_html_e( 'Quick Start: Connect Your AI Client', 'easy-mcp-ai' ); ?></h2>
			<p><?php esc_html_e( 'Example settings for connecting popular MCP clients to this server. Click a client to expand.', 'easy-mcp-ai' ); ?></p>
			<div class="wp-mcp-code-block" style="margin-bottom:16px;">
				<pre id="config-examples-endpoint-url"><?php echo esc_html( $endpoint_url ); ?></pre>
				<button type="button" class="button button-small wp-mcp-copy-btn" data-copy-target="config-examples-endpoint-url"><?php esc_html_e( 'Copy', 'easy-mcp-ai' ); ?></button>
			</div>

			<?php
			$guides_main   = array_filter( $client_guides, fn( $g ) => empty( $g['group'] ) );
			$guides_others = array_filter( $client_guides, fn( $g ) => ! empty( $g['group'] ) && 'others' === $g['group'] );

			






			$render_guide_body = function( array $guide, string $endpoint_url, string $tokens_link ) : void {
				?>
				<div class="wp-mcp-quickstart-body">
					<?php if ( ! empty( $guide['signup_link'] ) ) : ?>
						<p class="wp-mcp-mt-8">
							<a href="<?php echo esc_url( $guide['signup_link'] ); ?>" target="_blank" rel="noopener noreferrer" class="button button-primary button-small"><?php echo esc_html( ! empty( $guide['signup_label'] ) ? $guide['signup_label'] : __( 'Sign up', 'easy-mcp-ai' ) ); ?> <span class="dashicons dashicons-external" style="font-size:14px;width:14px;height:14px;vertical-align:middle;"></span></a>
							<?php if ( ! empty( $guide['signup_badge'] ) ) : ?>
								<span style="margin-left:8px;display:inline-block;background:#d4edda;color:#155724;border:1px solid #c3e6cb;border-radius:3px;padding:2px 8px;font-size:12px;font-weight:600;vertical-align:middle;"><?php echo esc_html( $guide['signup_badge'] ); ?></span>
							<?php endif; ?>
						</p>
						<?php if ( ! empty( $guide['signup_disclaimer'] ) ) : ?>
							<p class="description" style="font-size:11px;opacity:0.8;"><?php echo esc_html( $guide['signup_disclaimer'] ); ?></p>
						<?php endif; ?>
					<?php endif; ?>
					<?php if ( ! empty( $guide['oauth_steps'] ) ) : ?>
						<p class="description"><strong>⭐ <?php esc_html_e( 'Recommended: OAuth', 'easy-mcp-ai' ); ?></strong></p>
						<ol style="margin:4px 0 8px 20px;padding:0;">
							<?php foreach ( $guide['oauth_steps'] as $step ) : ?>
								<li class="description" style="margin-bottom:3px;"><?php echo esc_html( $step ); ?></li>
							<?php endforeach; ?>
						</ol>
						<?php if ( ! empty( $guide['oauth_config'] ) ) : ?>
							<div class="wp-mcp-code-block">
								<pre id="qs-<?php echo esc_attr( $guide['id'] ); ?>-oauth"><?php echo esc_html( sprintf( $guide['oauth_config'], esc_url( $endpoint_url ) ) ); ?></pre>
								<button type="button" class="button button-small wp-mcp-copy-btn" data-copy-target="qs-<?php echo esc_attr( $guide['id'] ); ?>-oauth"><?php esc_html_e( 'Copy', 'easy-mcp-ai' ); ?></button>
							</div>
						<?php endif; ?>
						<?php if ( ! empty( $guide['link'] ) ) : ?>
							<p class="wp-mcp-mt-8"><a href="<?php echo esc_url( $guide['link'] ); ?>" target="_blank" rel="noopener noreferrer" class="button button-small"><?php echo esc_html( ! empty( $guide['link_label'] ) ? $guide['link_label'] : __( 'Visit Website', 'easy-mcp-ai' ) ); ?> <span class="dashicons dashicons-external" style="font-size:14px;width:14px;height:14px;vertical-align:middle;"></span></a></p>
						<?php endif; ?>
						<div class="notice notice-warning inline" style="margin:8px 0 0;padding:6px 12px;">
							<p class="description"><strong><?php esc_html_e( 'Connection failing?', 'easy-mcp-ai' ); ?></strong> <?php esc_html_e( 'Disable any other MCP plugins on this site — AI clients may get confused when multiple OAuth endpoints are detected.', 'easy-mcp-ai' ); ?></p>
						</div>
					<?php endif; ?>
					<?php if ( ! empty( $guide['oauth_steps'] ) ) : ?>
						<p class="description" style="margin-top:16px;"><strong><?php esc_html_e( 'Alternative: Manual Token', 'easy-mcp-ai' ); ?></strong></p>
					<?php endif; ?>
					<?php if ( ! empty( $guide['cli_config'] ) ) : ?>
						<p class="description"><?php esc_html_e( 'Quick install (CLI):', 'easy-mcp-ai' ); ?></p>
						<div class="wp-mcp-code-block">
							<pre id="qs-<?php echo esc_attr( $guide['id'] ); ?>-cli"><?php echo esc_html( sprintf( $guide['cli_config'], esc_url( $endpoint_url ) ) ); ?></pre>
							<button type="button" class="button button-small wp-mcp-copy-btn" data-copy-target="qs-<?php echo esc_attr( $guide['id'] ); ?>-cli"><?php esc_html_e( 'Copy', 'easy-mcp-ai' ); ?></button>
						</div>
					<?php endif; ?>
					<p class="description"><?php echo esc_html( $guide['hint'] ); ?>
					<?php if ( ! empty( $guide['link'] ) ) : ?>
						<a href="<?php echo esc_url( $guide['link'] ); ?>" target="_blank" rel="noopener noreferrer" class="button button-small" style="margin-left:6px;vertical-align:middle;"><?php echo esc_html( ! empty( $guide['link_label'] ) ? $guide['link_label'] : __( 'Visit Website', 'easy-mcp-ai' ) ); ?> <span class="dashicons dashicons-external" style="font-size:14px;width:14px;height:14px;vertical-align:middle;"></span></a>
					<?php endif; ?>
					</p>
					<?php if ( ! empty( $guide['show_url_copy'] ) ) : ?>
						<p class="description"><strong><?php esc_html_e( 'Server URL', 'easy-mcp-ai' ); ?></strong></p>
						<div class="wp-mcp-code-block" style="margin-bottom:12px;">
							<pre id="qs-<?php echo esc_attr( $guide['id'] ); ?>-url"><?php echo esc_html( $endpoint_url ); ?></pre>
							<button type="button" class="button button-small wp-mcp-copy-btn" data-copy-target="qs-<?php echo esc_attr( $guide['id'] ); ?>-url"><?php esc_html_e( 'Copy', 'easy-mcp-ai' ); ?></button>
						</div>
						<p class="description"><strong><?php esc_html_e( 'Full configuration reference', 'easy-mcp-ai' ); ?></strong></p>
						<pre style="background:#f6f7f7;padding:10px 12px;border-radius:3px;font-size:12px;overflow-x:auto;"><?php echo esc_html( sprintf( $guide['config'], esc_url( $endpoint_url ) ) ); ?></pre>
					<?php else : ?>
					<div class="wp-mcp-code-block">
						<pre id="qs-<?php echo esc_attr( $guide['id'] ); ?>"><?php echo esc_html( sprintf( $guide['config'], esc_url( $endpoint_url ) ) ); ?></pre>
						<button type="button" class="button button-small wp-mcp-copy-btn" data-copy-target="qs-<?php echo esc_attr( $guide['id'] ); ?>"><?php esc_html_e( 'Copy', 'easy-mcp-ai' ); ?></button>
					</div>
					<?php endif; ?>
					<?php if ( ! empty( $guide['note'] ) ) : ?>
						<p class="description"><?php echo esc_html( $guide['note'] ); ?></p>
					<?php endif; ?>
					<p class="description"><?php
				/* translators: %s: link to API Tokens page */
				echo wp_kses_post( sprintf( __( 'Replace YOUR_API_TOKEN with a token from the %s page.', 'easy-mcp-ai' ), $tokens_link ) ); ?></p>
				</div>
				<?php
			};
			?>

			<div class="wp-mcp-quickstart-grid">
				<?php foreach ( $guides_main as $guide ) : ?>
				<details class="wp-mcp-quickstart-item">
					<summary><span><?php echo esc_html( $guide['name'] ); ?></span></summary>
					<?php $render_guide_body( $guide, $endpoint_url, $tokens_link ); ?>
				</details>
				<?php endforeach; ?>

				<?php if ( ! empty( $guides_others ) ) : ?>
				<details class="wp-mcp-quickstart-item wp-mcp-quickstart-item--group" style="grid-column: 1 / -1;">
					<summary><span><?php esc_html_e( 'Others', 'easy-mcp-ai' ); ?></span></summary>
					<div class="wp-mcp-quickstart-body" style="padding:0;">
						<div class="wp-mcp-quickstart-grid" style="margin:0;">
							<?php foreach ( $guides_others as $guide ) : ?>
							<details class="wp-mcp-quickstart-item">
								<summary><span><?php echo esc_html( $guide['name'] ); ?></span></summary>
								<?php $render_guide_body( $guide, $endpoint_url, $tokens_link ); ?>
							</details>
							<?php endforeach; ?>
						</div>
					</div>
				</details>
				<?php endif; ?>

				<details class="wp-mcp-quickstart-item" style="grid-column: 1 / -1;">
					<summary><span><?php esc_html_e( 'Generic MCP Client', 'easy-mcp-ai' ); ?></span></summary>
					<div class="wp-mcp-quickstart-body">
						<p class="description"><?php esc_html_e( 'For any MCP-compatible client, use the following settings:', 'easy-mcp-ai' ); ?></p>

						<details class="wp-mcp-quickstart-item" style="margin-top:12px;">
							<summary><span><?php esc_html_e( '⭐ OAuth 2.1 — Recommended', 'easy-mcp-ai' ); ?></span></summary>
							<div class="wp-mcp-quickstart-body">
								<p class="description"><?php esc_html_e( 'For clients that support OAuth 2.1 (e.g. Claude Desktop, Claude.ai, Cursor, Windsurf), point the client at the MCP endpoint URL below. The client will auto-discover OAuth, prompt you to log in, and manage tokens automatically — no manual token needed.', 'easy-mcp-ai' ); ?></p>
								<table class="widefat striped">
									<tbody>
										<tr>
											<th><?php esc_html_e( 'Transport', 'easy-mcp-ai' ); ?></th>
											<td><code>Streamable HTTP</code></td>
										</tr>
										<tr>
											<th><?php esc_html_e( 'MCP Endpoint URL', 'easy-mcp-ai' ); ?></th>
											<td><code><?php echo esc_url( $endpoint_url ); ?></code> <button type="button" class="button button-small wp-mcp-copy-btn" data-copy="<?php echo esc_attr( $endpoint_url ); ?>"><?php esc_html_e( 'Copy', 'easy-mcp-ai' ); ?></button></td>
										</tr>
										<tr>
											<th><?php esc_html_e( 'Auth method', 'easy-mcp-ai' ); ?></th>
											<td><?php esc_html_e( 'OAuth 2.1 (auto-discovered)', 'easy-mcp-ai' ); ?></td>
										</tr>
									</tbody>
								</table>
								<div class="notice notice-warning inline" style="margin:8px 0 0;padding:6px 12px;">
									<p class="description"><strong><?php esc_html_e( 'Connection failing?', 'easy-mcp-ai' ); ?></strong> <?php esc_html_e( 'Disable any other MCP plugins on this site — AI clients may get confused when multiple OAuth endpoints are detected.', 'easy-mcp-ai' ); ?></p>
								</div>
							</div>
						</details>

						<details class="wp-mcp-quickstart-item" style="margin-top:8px;">
							<summary><span><?php esc_html_e( 'Bearer Token (Authorization Header)', 'easy-mcp-ai' ); ?></span></summary>
							<div class="wp-mcp-quickstart-body">
								<p class="description"><?php esc_html_e( 'For clients that do not support OAuth, generate a token on the API Tokens page and pass it as a header.', 'easy-mcp-ai' ); ?></p>
								<table class="widefat striped">
									<tbody>
										<tr>
											<th><?php esc_html_e( 'Transport', 'easy-mcp-ai' ); ?></th>
											<td><code>Streamable HTTP</code></td>
										</tr>
										<tr>
											<th><?php esc_html_e( 'Endpoint URL', 'easy-mcp-ai' ); ?></th>
											<td><code><?php echo esc_url( $endpoint_url ); ?></code> <button type="button" class="button button-small wp-mcp-copy-btn" data-copy="<?php echo esc_attr( $endpoint_url ); ?>"><?php esc_html_e( 'Copy', 'easy-mcp-ai' ); ?></button></td>
										</tr>
										<tr>
											<th><?php esc_html_e( 'Authentication', 'easy-mcp-ai' ); ?></th>
											<td><code>Authorization: Bearer YOUR_API_TOKEN</code></td>
										</tr>
										<tr>
											<th><?php esc_html_e( 'Content-Type', 'easy-mcp-ai' ); ?></th>
											<td><code>application/json</code></td>
										</tr>
									</tbody>
								</table>
							</div>
						</details>

						<details class="wp-mcp-quickstart-item" style="margin-top:8px;">
							<summary><span><?php esc_html_e( 'Token in URL (Last Resort)', 'easy-mcp-ai' ); ?></span></summary>
							<div class="wp-mcp-quickstart-body">
								<p class="description"><?php esc_html_e( 'For clients that cannot set headers:', 'easy-mcp-ai' ); ?></p>
								<code><?php echo esc_url( $endpoint_url ); ?>/YOUR_API_TOKEN</code> <button type="button" class="button button-small wp-mcp-copy-btn" data-copy="<?php echo esc_attr( $endpoint_url ); ?>/YOUR_API_TOKEN"><?php esc_html_e( 'Copy', 'easy-mcp-ai' ); ?></button>
								<div class="notice notice-warning inline wp-mcp-mt-8">
									<p><?php esc_html_e( '⚠ Security note: URL-based tokens appear in server access logs, WordPress debug logs, and browser history. Use the Authorization header method whenever possible.', 'easy-mcp-ai' ); ?></p>
								</div>
							</div>
						</details>
					</div>
				</details>
			</div><!-- .wp-mcp-quickstart-grid -->
		</div><!-- Quick Start Guides card -->

		<!-- Server Status Card -->
		<div class="wp-mcp-card">
			<h2><?php esc_html_e( 'Server Status', 'easy-mcp-ai' ); ?></h2>
			<table class="widefat striped">
				<tbody>
					<tr>
						<th><?php esc_html_e( 'Status', 'easy-mcp-ai' ); ?></th>
						<td><span class="wp-mcp-badge wp-mcp-badge-active"><?php esc_html_e( 'Active', 'easy-mcp-ai' ); ?></span></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Protocol Version', 'easy-mcp-ai' ); ?></th>
						<td><code>2025-11-25</code> <small>(<?php esc_html_e( 'also supports 2025-06-18, 2025-03-26', 'easy-mcp-ai' ); ?>)</small></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Plugin Version', 'easy-mcp-ai' ); ?></th>
						<td><code><?php echo esc_html( EASY_MCP_AI_VERSION ); ?></code></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'PHP Version', 'easy-mcp-ai' ); ?></th>
						<td><code><?php echo esc_html( PHP_VERSION ); ?></code></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Active Tokens', 'easy-mcp-ai' ); ?></th>
						<td><?php if ( $token_count > 0 ) : ?><a href="<?php echo esc_url( $tokens_url ); ?>"><?php echo esc_html( $token_count ); ?></a><?php else : ?><?php echo esc_html( $token_count ); ?><?php endif; ?></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Active Clients', 'easy-mcp-ai' ); ?></th>
						<td><?php if ( $oauth_client_count > 0 ) : ?><a href="<?php echo esc_url( $oauth_url ); ?>"><?php echo esc_html( $oauth_client_count ); ?></a><?php else : ?><?php echo esc_html( $oauth_client_count ); ?><?php endif; ?></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Registered Tools', 'easy-mcp-ai' ); ?></th>
						<td><?php echo esc_html( $tool_count ); ?></td>
					</tr>
				</tbody>
			</table>
		</div>

		<!-- Available Tools Card -->
		<div class="wp-mcp-card wp-mcp-card-full">
			<h2><?php esc_html_e( 'Available Tools', 'easy-mcp-ai' ); ?></h2>
			<p><?php
			/* translators: %d: number of registered MCP tools */
			printf( esc_html__( '%d tools are registered and available for MCP clients.', 'easy-mcp-ai' ), absint( $tool_count ) ); ?></p>
			<ul class="description" style="margin-top:4px; list-style: disc; padding-left: 20px;">
				<li>
					<?php
					printf(
						/* translators: 1: link to Settings page, 2: link to Plugin Integrations page, 3: link to Abilities page, 4: link to External Data page. */
						esc_html__( 'To enable or disable tools, visit the %1$s, %2$s, %3$s, or %4$s page — disabled tools will not appear in this list.', 'easy-mcp-ai' ),
						'<a href="' . esc_url( admin_url( 'admin.php?page=easy-mcp-ai-settings' ) ) . '">' . esc_html__( 'Settings', 'easy-mcp-ai' ) . '</a>',
						'<a href="' . esc_url( admin_url( 'admin.php?page=easy-mcp-ai-plugin-integrations' ) ) . '">' . esc_html__( 'Plugin Integrations', 'easy-mcp-ai' ) . '</a>',
						'<a href="' . esc_url( admin_url( 'admin.php?page=easy-mcp-ai-abilities' ) ) . '">' . esc_html__( 'Abilities', 'easy-mcp-ai' ) . '</a>',
						'<a href="' . esc_url( admin_url( 'admin.php?page=easy-mcp-ai-external-data' ) ) . '">' . esc_html__( 'External Data', 'easy-mcp-ai' ) . '</a>'
					);
					?>
				</li>
			</ul>

			<?php
			$hints = isset( $tool_groups['hints'] ) ? $tool_groups['hints'] : array();

			
			if ( ! empty( $hints['has_global_overrides'] ) ) :
				$settings_link = '<a href="' . esc_url( admin_url( 'admin.php?page=easy-mcp-ai-settings' ) ) . '">' . esc_html__( 'Settings', 'easy-mcp-ai' ) . '</a>';
			?>
				<div class="wp-mcp-hint wp-mcp-hint-info">
					<span class="dashicons dashicons-filter" aria-hidden="true"></span>
					<span><?php
						/* translators: %s: link to Settings page */
						echo wp_kses_post( sprintf( __( 'Some tools are hidden by your global filters in %s.', 'easy-mcp-ai' ), $settings_link ) );
					?></span>
				</div>
			<?php endif; ?>

			<?php
			
			$bucket_links = array();
			if ( ! empty( $hints['disabled_abilities_present'] ) ) {
				$bucket_links[] = '<a href="' . esc_url( admin_url( 'admin.php?page=easy-mcp-ai-abilities' ) ) . '">' . esc_html__( 'Abilities', 'easy-mcp-ai' ) . '</a>';
			}
			if ( ! empty( $hints['disabled_plugin_tools_present'] ) ) {
				$bucket_links[] = '<a href="' . esc_url( admin_url( 'admin.php?page=easy-mcp-ai-plugin-integrations' ) ) . '">' . esc_html__( 'Plugin Integrations', 'easy-mcp-ai' ) . '</a>';
			}
			if ( ! empty( $hints['disabled_ga_present'] ) || ! empty( $hints['disabled_gsc_present'] ) ) {
				$bucket_links[] = '<a href="' . esc_url( admin_url( 'admin.php?page=easy-mcp-ai-external-data' ) ) . '">' . esc_html__( 'External Data', 'easy-mcp-ai' ) . '</a>';
			}
			if ( ! empty( $bucket_links ) ) :
				$count = count( $bucket_links );
				if ( 1 === $count ) {
					$joined = $bucket_links[0];
				} elseif ( 2 === $count ) {
					/* translators: separator between two page links */
					$joined = $bucket_links[0] . ' ' . esc_html__( 'or', 'easy-mcp-ai' ) . ' ' . $bucket_links[1];
				} else {
					$last   = array_pop( $bucket_links );
					$joined = implode( ', ', $bucket_links ) . ', ' . esc_html__( 'or', 'easy-mcp-ai' ) . ' ' . $last;
				}
			?>
				<div class="wp-mcp-hint wp-mcp-hint-warn">
					<span class="dashicons dashicons-warning" aria-hidden="true"></span>
					<span><?php
						/* translators: %s: list of admin page links (Abilities / Plugin Integrations / External Data) */
						echo wp_kses_post( sprintf( __( 'Some installed tools are turned off — re-enable in %s.', 'easy-mcp-ai' ), $joined ) );
					?></span>
				</div>
			<?php endif; ?>

			<?php
			
			if ( ! empty( $hints['ga_missing'] ) || ! empty( $hints['gsc_missing'] ) ) :
				$ext_link = '<a href="' . esc_url( admin_url( 'admin.php?page=easy-mcp-ai-external-data' ) ) . '">' . esc_html__( 'External Data', 'easy-mcp-ai' ) . '</a>';
				if ( ! empty( $hints['ga_missing'] ) && ! empty( $hints['gsc_missing'] ) ) {
					/* translators: %s: link to External Data page */
					$msg = sprintf( __( 'Google Analytics and Google Search Console need a service account in %s to expose their tools.', 'easy-mcp-ai' ), $ext_link );
				} elseif ( ! empty( $hints['ga_missing'] ) ) {
					/* translators: %s: link to External Data page */
					$msg = sprintf( __( 'Google Analytics needs a service account in %s to expose its tools.', 'easy-mcp-ai' ), $ext_link );
				} else {
					/* translators: %s: link to External Data page */
					$msg = sprintf( __( 'Google Search Console needs a service account in %s to expose its tools.', 'easy-mcp-ai' ), $ext_link );
				}
			?>
				<div class="wp-mcp-hint wp-mcp-hint-warn">
					<span class="dashicons dashicons-admin-network" aria-hidden="true"></span>
					<span><?php echo wp_kses_post( $msg ); ?></span>
				</div>
			<?php endif; ?>

			<div class="wp-mcp-hint wp-mcp-hint-info">
				<span class="dashicons dashicons-admin-network" aria-hidden="true"></span>
				<span><?php
					$tokens_oauth_link = '<a href="' . esc_url( admin_url( 'admin.php?page=easy-mcp-ai-tokens' ) ) . '">' . esc_html__( 'API Token &amp; OAuth', 'easy-mcp-ai' ) . '</a>';
					/* translators: %s: link to Tokens & OAuth page */
					echo wp_kses_post( sprintf( __( 'Token permissions and OAuth scopes may further limit which tools your AI client can see. Review access in %s.', 'easy-mcp-ai' ), $tokens_oauth_link ) );
				?></span>
			</div>

			<?php
			$render_tool_chips = function( array $tools ) {
				echo '<div class="wp-mcp-tools-list" style="margin:8px 0 4px;">';
				foreach ( $tools as $def ) {
					$name = is_array( $def ) ? $def['name'] : $def;
					echo '<span class="wp-mcp-tool-chip"><code>' . esc_html( $name ) . '</code></span>';
				}
				echo '</div>';
			};
			?>

			<!-- Core Tools -->
			<details class="wp-mcp-quickstart-item" style="margin-top:12px;">
				<summary><span><?php
					/* translators: %d: number of core tools */
					printf( esc_html__( 'Core (%d tools)', 'easy-mcp-ai' ), absint( array_sum( array_map( 'count', $tool_groups['core'] ) ) ) );
				?></span></summary>
				<div class="wp-mcp-quickstart-body">
					<?php if ( empty( $tool_groups['core'] ) ) : ?>
						<p class="description"><?php esc_html_e( 'No core tools are currently registered.', 'easy-mcp-ai' ); ?></p>
					<?php else : ?>
						<?php foreach ( $tool_groups['core'] as $label => $tools ) : ?>
							<details class="wp-mcp-quickstart-item" style="margin-top:6px;">
								<summary><span><?php echo esc_html( $label ); ?> <small style="font-weight:normal;opacity:0.7;">(<?php echo absint( count( $tools ) ); ?>)</small></span></summary>
								<div class="wp-mcp-quickstart-body">
									<?php $render_tool_chips( $tools ); ?>
								</div>
							</details>
						<?php endforeach; ?>
					<?php endif; ?>
				</div>
			</details>

			<!-- Plugin Tools: always shows all supported plugins with status -->
			<?php
			$plugin_active_count = 0;
			foreach ( $tool_groups['plugins'] as $p ) {
				if ( 'active' === $p['status'] ) {
					$plugin_active_count += count( $p['tools'] );
				}
			}
			?>
			<details class="wp-mcp-quickstart-item" style="margin-top:8px;">
				<summary><span><?php
					/* translators: %d: number of plugin tools */
					printf( esc_html__( 'Plugins (%d tools)', 'easy-mcp-ai' ), absint( $plugin_active_count ) );
				?></span></summary>
				<div class="wp-mcp-quickstart-body">
					<?php foreach ( $tool_groups['plugins'] as $plugin_label => $plugin_data ) : ?>
						<details class="wp-mcp-quickstart-item" style="margin-top:6px;">
							<summary><span>
								<?php echo esc_html( $plugin_label ); ?>
								<?php if ( 'active' === $plugin_data['status'] ) : ?>
									<small style="font-weight:normal;opacity:0.7;">(<?php echo absint( count( $plugin_data['tools'] ) ); ?> tools)</small>
								<?php elseif ( 'not_installed' === $plugin_data['status'] ) : ?>
									<small style="font-weight:normal;opacity:0.55;">— <?php esc_html_e( 'Not installed', 'easy-mcp-ai' ); ?></small>
								<?php else : ?>
									<small style="font-weight:normal;opacity:0.55;">— <?php esc_html_e( 'Installed, no tools active', 'easy-mcp-ai' ); ?></small>
								<?php endif; ?>
							</span></summary>
							<div class="wp-mcp-quickstart-body">
								<?php if ( 'active' === $plugin_data['status'] ) : ?>
									<?php $render_tool_chips( $plugin_data['tools'] ); ?>
								<?php elseif ( 'not_installed' === $plugin_data['status'] ) : ?>
									<p class="description"><?php
									/* translators: %s: plugin name */
									printf( esc_html__( '%s is not installed or not active. Install and activate it to unlock these MCP tools.', 'easy-mcp-ai' ), esc_html( $plugin_label ) ); ?></p>
								<?php else : ?>
									<p class="description"><?php
									$integrations_link = '<a href="' . esc_url( admin_url( 'admin.php?page=easy-mcp-ai-plugin-integrations' ) ) . '">' . esc_html__( 'Plugin Integrations', 'easy-mcp-ai' ) . '</a>';
									/* translators: 1: plugin name, 2: Plugin Integrations page link */
									echo wp_kses_post( sprintf( __( '%1$s installed but no tools activated. Please activate in %2$s.', 'easy-mcp-ai' ), esc_html( $plugin_label ), $integrations_link ) );
								?></p>
								<?php endif; ?>
							</div>
						</details>
					<?php endforeach; ?>
				</div>
			</details>

			<!-- External Data Tools (GA, GSC) -->
			<?php
			$external_active_count = 0;
			foreach ( $tool_groups['external'] as $e ) {
				if ( 'active' === $e['status'] ) {
					$external_active_count += count( $e['tools'] );
				}
			}
			$external_data_url = esc_url( admin_url( 'admin.php?page=easy-mcp-ai-external-data' ) );
			?>
			<details class="wp-mcp-quickstart-item" style="margin-top:8px;">
				<summary><span><?php
					/* translators: %d: number of external data tools */
					printf( esc_html__( 'External Data (%d tools)', 'easy-mcp-ai' ), absint( $external_active_count ) );
				?></span></summary>
				<div class="wp-mcp-quickstart-body">
					<p class="description"><?php
						$ext_link = '<a href="' . $external_data_url . '">' . esc_html__( 'External Data', 'easy-mcp-ai' ) . '</a>';
						/* translators: %s: link to External Data settings page */
						echo wp_kses_post( sprintf( __( 'Configure credentials in %s to activate these tools.', 'easy-mcp-ai' ), $ext_link ) );
					?></p>
					<?php foreach ( $tool_groups['external'] as $ext_label => $ext_data ) : ?>
						<details class="wp-mcp-quickstart-item" style="margin-top:6px;">
							<summary><span>
								<?php echo esc_html( $ext_label ); ?>
								<?php if ( 'active' === $ext_data['status'] ) : ?>
									<small style="font-weight:normal;opacity:0.7;">(<?php echo absint( count( $ext_data['tools'] ) ); ?> tools)</small>
								<?php elseif ( 'not_configured' === $ext_data['status'] ) : ?>
									<small style="font-weight:normal;opacity:0.55;">— <?php esc_html_e( 'Not configured', 'easy-mcp-ai' ); ?></small>
								<?php else : ?>
									<small style="font-weight:normal;opacity:0.55;">— <?php esc_html_e( 'Configured, no tools active', 'easy-mcp-ai' ); ?></small>
								<?php endif; ?>
							</span></summary>
							<div class="wp-mcp-quickstart-body">
								<?php if ( 'active' === $ext_data['status'] ) : ?>
									<?php $render_tool_chips( $ext_data['tools'] ); ?>
								<?php elseif ( 'not_configured' === $ext_data['status'] ) : ?>
									<p class="description"><?php
										$ext_link2 = '<a href="' . $external_data_url . '">' . esc_html__( 'External Data', 'easy-mcp-ai' ) . '</a>';
										/* translators: 1: integration name, 2: External Data page link */
										echo wp_kses_post( sprintf( __( '%1$s credentials are not configured. Add a service account in %2$s to enable these tools.', 'easy-mcp-ai' ), esc_html( $ext_label ), $ext_link2 ) );
									?></p>
								<?php else : ?>
									<p class="description"><?php esc_html_e( 'Credentials configured but no tools are active.', 'easy-mcp-ai' ); ?></p>
								<?php endif; ?>
							</div>
						</details>
					<?php endforeach; ?>
				</div>
			</details>

			<!-- Abilities: Core (flat) + one collapsible per plugin -->
			<?php
			$abilities_tool_count = 0;
			foreach ( $tool_groups['abilities'] as $group_data ) {
				$abilities_tool_count += count( $group_data['tools'] );
			}
			$integrations_url = admin_url( 'admin.php?page=easy-mcp-ai-plugin-integrations' );
			?>
			<details class="wp-mcp-quickstart-item" style="margin-top:8px;">
				<summary><span><?php
					/* translators: %d: number of registered abilities */
					printf( esc_html__( 'Abilities (%d tools)', 'easy-mcp-ai' ), absint( $abilities_tool_count ) );
				?></span></summary>
				<div class="wp-mcp-quickstart-body">
					<?php if ( empty( $tool_groups['abilities'] ) ) : ?>
						<p class="description"><?php esc_html_e( 'No abilities are currently registered. Abilities require WordPress 6.9+ and plugins that implement wp_register_ability().', 'easy-mcp-ai' ); ?></p>
					<?php else : ?>
						<?php foreach ( $tool_groups['abilities'] as $group_label => $group_data ) :
							$tools    = $group_data['tools'];
							$is_known = ! empty( $group_data['is_known'] );
						?>
							<?php if ( 'Core' === $group_label ) : ?>
								<div style="margin-top:8px;">
									<strong><?php esc_html_e( 'Core', 'easy-mcp-ai' ); ?></strong>
									<?php if ( empty( $tools ) ) : ?>
										<p class="description" style="margin-top:4px;"><?php esc_html_e( 'No core abilities are registered yet.', 'easy-mcp-ai' ); ?></p>
									<?php else : ?>
										<?php $render_tool_chips( $tools ); ?>
									<?php endif; ?>
								</div>
							<?php else : ?>
								<details class="wp-mcp-quickstart-item" style="margin-top:6px;">
									<summary><span>
										<?php echo esc_html( $group_label ); ?>
										<?php if ( ! empty( $tools ) ) : ?>
											<small style="font-weight:normal;opacity:0.7;">(<?php echo absint( count( $tools ) ); ?> abilities)</small>
										<?php elseif ( ! empty( $group_data['has_abilities'] ) ) : ?>
											<small style="font-weight:normal;opacity:0.55;">— <?php esc_html_e( 'Have abilities but not activated', 'easy-mcp-ai' ); ?></small>
										<?php else : ?>
											<small style="font-weight:normal;opacity:0.55;">— <?php esc_html_e( 'No abilities', 'easy-mcp-ai' ); ?></small>
										<?php endif; ?>
									</span></summary>
									<div class="wp-mcp-quickstart-body">
										<?php if ( ! empty( $tools ) ) : ?>
											<?php $render_tool_chips( $tools ); ?>
										<?php elseif ( ! empty( $group_data['has_abilities'] ) ) : ?>
											<?php  ?>
											<p class="description"><?php
												$abilities_link = '<a href="' . esc_url( admin_url( 'admin.php?page=easy-mcp-ai-abilities' ) ) . '">' . esc_html__( 'Abilities', 'easy-mcp-ai' ) . '</a>';
												/* translators: 1: plugin name, 2: Abilities page link */
												echo wp_kses_post( sprintf( __( '%1$s has registered abilities but they are not currently active in Easy MCP AI. Enable them in %2$s.', 'easy-mcp-ai' ), esc_html( $group_label ), $abilities_link ) );
											?></p>
										<?php else : ?>
											<?php  ?>
											<p class="description"><?php esc_html_e( 'This plugin does not expose any abilities. Ask the plugin developer to implement them via wp_register_ability() and they will automatically appear here.', 'easy-mcp-ai' ); ?></p>
											<?php if ( $is_known ) : ?>
												<p class="description"><?php
													$link = '<a href="' . esc_url( $integrations_url ) . '">' . esc_html__( 'Plugin Integrations', 'easy-mcp-ai' ) . '</a>';
													/* translators: 1: plugin name, 2: Plugin Integrations link */
													echo wp_kses_post( sprintf( __( 'We do support %1$s without abilities — see available tools in %2$s.', 'easy-mcp-ai' ), esc_html( $group_label ), $link ) );
												?></p>
											<?php endif; ?>
										<?php endif; ?>
									</div>
								</details>
							<?php endif; ?>
						<?php endforeach; ?>
					<?php endif; ?>
				</div>
			</details>

		</div>

	</div>
</div>
<?php
}
easy_mcp_ai_view_dashboard( $endpoint_url, $token_count, $tool_count, $tool_groups, $client_guides, isset( $oauth_client_count ) ? $oauth_client_count : 0 );
