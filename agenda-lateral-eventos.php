<?php
/**
 * Plugin Name: Agenda de Eventos
 * Description: Plugin Agenda de Eventos para WordPress com agenda completa, painel lateral, filtros, destaques e personalização.
 * Version: 3.8
 * Author: Lygia Teixeira
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html
 * Text Domain: agenda-lateral-eventos
 */

if (!defined('ABSPATH')) exit;

define('ALE_VERSION', '3.8');
define('ALE_URL', plugin_dir_url(__FILE__));
define('ALE_PATH', plugin_dir_path(__FILE__));

class ALE_Plugin {

    public function __construct() {
        add_action('init', [$this, 'register_event_cpt']);
        add_action('add_meta_boxes', [$this, 'add_meta_boxes']);
        add_action('save_post_ale_evento', [$this, 'save_event_meta']);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_assets']);
        add_action('wp_footer', [$this, 'render_floating_agenda']);
        add_shortcode('agenda_eventos', [$this, 'agenda_shortcode']);

        add_action('admin_menu', [$this, 'settings_menu']);
        add_action('admin_init', [$this, 'register_settings']);
        add_action('admin_post_ale_reset_settings', [$this, 'handle_reset_settings']);

        // Tela própria de cadastro de eventos.
        add_action('admin_menu', [$this, 'custom_add_event_menu'], 20);
        add_action('load-post-new.php', [$this, 'redirect_core_new_event']);
        add_action('load-post.php', [$this, 'redirect_core_edit_event']);
        add_filter('post_row_actions', [$this, 'event_row_actions'], 10, 2);
        add_action('admin_action_ale_duplicate_event', [$this, 'handle_duplicate_event']);
        add_action('admin_notices', [$this, 'admin_notices']);
        add_action('admin_enqueue_scripts', [$this, 'admin_media_assets']);
        add_action('init', [$this, 'ensure_default_categories'], 20);

        // Restringe o gerenciamento de eventos apenas a administradores.
        register_activation_hook(__FILE__, [$this, 'grant_admin_capabilities']);
        add_action('admin_init', [$this, 'sync_admin_capabilities']);
    }

    private function event_capabilities() {
        return [
            'edit_ale_evento', 'read_ale_evento', 'delete_ale_evento',
            'edit_ale_eventos', 'edit_others_ale_eventos', 'publish_ale_eventos',
            'read_private_ale_eventos', 'delete_ale_eventos',
            'delete_private_ale_eventos', 'delete_published_ale_eventos',
            'delete_others_ale_eventos', 'edit_private_ale_eventos',
            'edit_published_ale_eventos',
        ];
    }

    public function grant_admin_capabilities() {
        $role = get_role('administrator');
        if ($role) {
            foreach ($this->event_capabilities() as $cap) {
                $role->add_cap($cap);
            }
        }
        update_option('ale_caps_version', ALE_VERSION);
    }

    public function sync_admin_capabilities() {
        if (get_option('ale_caps_version') === ALE_VERSION) return;
        $this->grant_admin_capabilities();
    }

    public function register_event_cpt() {
        register_post_type('ale_evento', [
            'labels' => [
                'name' => 'Eventos',
                'singular_name' => 'Evento',
                'add_new' => 'Adicionar evento',
                'add_new_item' => 'Adicionar novo evento',
                'edit_item' => 'Editar evento',
                'new_item' => 'Novo evento',
                'view_item' => 'Ver evento',
                'search_items' => 'Buscar eventos',
                'not_found' => 'Nenhum evento encontrado',
                'menu_name' => 'Agenda de Eventos',
            ],
            'public' => true,
            'show_in_rest' => true,
            'menu_icon' => 'dashicons-calendar-alt',
            'supports' => ['title', 'editor', 'thumbnail', 'excerpt'],
            'has_archive' => false,
            'rewrite' => ['slug' => 'evento'],
            'capability_type' => 'ale_evento',
            'map_meta_cap' => true,
        ]);

        register_taxonomy('ale_categoria', ['ale_evento'], [
            'labels' => [
                'name' => 'Categorias',
                'singular_name' => 'Categoria',
            ],
            'public' => true,
            'show_in_rest' => true,
            'hierarchical' => true,
            'rewrite' => ['slug' => 'categoria-evento'],
        ]);
    }

    public function ensure_default_categories() {
        $defaults = ['Exposição','Shows','Esporte','Cursos','Palestras','Festas','Cultura','Reuniões','Outros'];
        foreach ($defaults as $name) {
            if (!term_exists($name, 'ale_categoria')) {
                wp_insert_term($name, 'ale_categoria');
            }
        }
    }

    public function add_meta_boxes() {
        add_meta_box(
            'ale_dados_evento',
            'Dados do evento',
            [$this, 'event_meta_box'],
            'ale_evento',
            'normal',
            'high'
        );
    }

    public function event_meta_box($post) {
        wp_nonce_field('ale_save_event', 'ale_event_nonce');

        $inicio_data = get_post_meta($post->ID, '_ale_inicio_data', true);
        $inicio_hora = get_post_meta($post->ID, '_ale_inicio_hora', true);
        $fim_data    = get_post_meta($post->ID, '_ale_fim_data', true);
        $fim_hora    = get_post_meta($post->ID, '_ale_fim_hora', true);
        $local       = get_post_meta($post->ID, '_ale_local', true);
        $link        = get_post_meta($post->ID, '_ale_link', true);
        $destaque    = get_post_meta($post->ID, '_ale_destaque', true);
        if ($post->post_status === 'auto-draft' && $destaque === '') $destaque = '1';
        ?>
        <style>
            .ale-admin-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}
            .ale-admin-field label{font-weight:600;display:block;margin-bottom:6px}
            .ale-admin-field input{width:100%}
            @media(max-width:782px){.ale-admin-grid{grid-template-columns:1fr}}
        </style>
        <div class="ale-admin-grid">
            <div class="ale-admin-field">
                <label for="ale_inicio_data">Data de início</label>
                <input type="date" id="ale_inicio_data" name="ale_inicio_data" value="<?php echo esc_attr($inicio_data); ?>">
            </div>
            <div class="ale-admin-field">
                <label for="ale_inicio_hora">Hora de início</label>
                <input type="time" id="ale_inicio_hora" name="ale_inicio_hora" value="<?php echo esc_attr($inicio_hora); ?>">
            </div>
            <div class="ale-admin-field">
                <label for="ale_fim_data">Data de encerramento</label>
                <input type="date" id="ale_fim_data" name="ale_fim_data" value="<?php echo esc_attr($fim_data); ?>">
            </div>
            <div class="ale-admin-field">
                <label for="ale_fim_hora">Hora de encerramento</label>
                <input type="time" id="ale_fim_hora" name="ale_fim_hora" value="<?php echo esc_attr($fim_hora); ?>">
            </div>
            <div class="ale-admin-field">
                <label for="ale_local">Local</label>
                <input type="text" id="ale_local" name="ale_local" value="<?php echo esc_attr($local); ?>" placeholder="Ex.: Centro Cultural">
            </div>
            <div class="ale-admin-field">
                <label for="ale_link">Link externo / inscrição</label>
                <input type="url" id="ale_link" name="ale_link" value="<?php echo esc_attr($link); ?>" placeholder="https://">
            </div>
        </div>
        <p style="margin-top:18px">
            <label>
                <input type="checkbox" name="ale_destaque" value="1" <?php checked($destaque, '1'); ?>>
                Exibir como destaque na agenda lateral
            </label>
        </p>
        <?php
    }

    public function save_event_meta($post_id) {
        if (!isset($_POST['ale_event_nonce']) || !wp_verify_nonce($_POST['ale_event_nonce'], 'ale_save_event')) return;
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
        if (!current_user_can('edit_post', $post_id)) return;

        $fields = [
            'ale_inicio_data' => '_ale_inicio_data',
            'ale_inicio_hora' => '_ale_inicio_hora',
            'ale_fim_data'    => '_ale_fim_data',
            'ale_fim_hora'    => '_ale_fim_hora',
            'ale_local'       => '_ale_local',
            'ale_link'        => '_ale_link',
        ];

        foreach ($fields as $post_key => $meta_key) {
            if (isset($_POST[$post_key])) {
                $value = $post_key === 'ale_link'
                    ? esc_url_raw($_POST[$post_key])
                    : sanitize_text_field($_POST[$post_key]);
                update_post_meta($post_id, $meta_key, $value);
            }
        }

        update_post_meta($post_id, '_ale_destaque', isset($_POST['ale_destaque']) ? '1' : '0');
    }

    private function calendar_icon_svg() {
        return '<svg class="ale-calendar-svg" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
            <path d="M7 2a1 1 0 0 1 1 1v1h8V3a1 1 0 1 1 2 0v1h1a3 3 0 0 1 3 3v12a3 3 0 0 1-3 3H5a3 3 0 0 1-3-3V7a3 3 0 0 1 3-3h1V3a1 1 0 0 1 1-1Zm12 8H5v9a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-9ZM6 6a1 1 0 0 0-1 1v1h14V7a1 1 0 0 0-1-1H6Zm2 7h2v2H8v-2Zm3 0h2v2h-2v-2Zm3 0h2v2h-2v-2Zm-6 3h2v2H8v-2Zm3 0h2v2h-2v-2Z" fill="currentColor"/>
        </svg>';
    }

    public function sanitize_agenda_header_style($value) {
        return in_array($value, ['flat', 'balloon'], true) ? $value : 'flat';
    }

    public function sanitize_hex_color_setting($value) {
        $value = sanitize_hex_color($value);
        return $value ?: '';
    }

    public function enqueue_assets() {
        wp_enqueue_style('ale-front', ALE_URL . 'assets/css/front.css', [], ALE_VERSION);
        wp_enqueue_script('ale-front', ALE_URL . 'assets/js/front.js', [], ALE_VERSION, true);

        $colors = [
            'event_bg'          => get_option('ale_color_event_bg', '#ffffff'),
            'agenda_bg'         => get_option('ale_color_agenda_bg', '#edf5fc'),
            'text'              => get_option('ale_color_text', '#1f2937'),
            'agenda_title'      => get_option('ale_color_agenda_title', '#1f2937'),
            'agenda_intro_text' => get_option('ale_color_agenda_intro_text', '#475467'),
            'details_bg'        => get_option('ale_color_details_bg', '#ffffff'),
            'details_text'      => get_option('ale_color_details_text', '#26303a'),
            'external_bg'       => get_option('ale_color_external_bg', '#0b66b2'),
            'external_text'     => get_option('ale_color_external_text', '#ffffff'),
            'status_ongoing_bg' => get_option('ale_color_status_ongoing_bg', '#e8f7ee'),
            'status_ongoing_tx' => get_option('ale_color_status_ongoing_text', '#18794e'),
            'status_future_bg'  => get_option('ale_color_status_future_bg', '#eaf3ff'),
            'status_future_tx'  => get_option('ale_color_status_future_text', '#175cd3'),
            'status_closed_bg'  => get_option('ale_color_status_closed_bg', '#fff0ec'),
            'status_closed_tx'  => get_option('ale_color_status_closed_text', '#b42318'),
        ];

        foreach ($colors as $key => $value) {
            $colors[$key] = sanitize_hex_color($value) ?: '';
        }

        $inline = ':root{' .
            '--ale-event-bg:' . ($colors['event_bg'] ?: '#ffffff') . ';' .
            '--ale-agenda-bg:' . ($colors['agenda_bg'] ?: '#edf5fc') . ';' .
            '--ale-custom-text:' . ($colors['text'] ?: '#1f2937') . ';' .
            '--ale-agenda-title-color:' . ($colors['agenda_title'] ?: '#1f2937') . ';' .
            '--ale-agenda-intro-color:' . ($colors['agenda_intro_text'] ?: '#475467') . ';' .
            '--ale-details-bg:' . ($colors['details_bg'] ?: '#ffffff') . ';' .
            '--ale-details-text:' . ($colors['details_text'] ?: '#26303a') . ';' .
            '--ale-external-bg:' . ($colors['external_bg'] ?: '#0b66b2') . ';' .
            '--ale-external-text:' . ($colors['external_text'] ?: '#ffffff') . ';' .
            '--ale-status-ongoing-bg:' . ($colors['status_ongoing_bg'] ?: '#e8f7ee') . ';' .
            '--ale-status-ongoing-text:' . ($colors['status_ongoing_tx'] ?: '#18794e') . ';' .
            '--ale-status-future-bg:' . ($colors['status_future_bg'] ?: '#eaf3ff') . ';' .
            '--ale-status-future-text:' . ($colors['status_future_tx'] ?: '#175cd3') . ';' .
            '--ale-status-closed-bg:' . ($colors['status_closed_bg'] ?: '#fff0ec') . ';' .
            '--ale-status-closed-text:' . ($colors['status_closed_tx'] ?: '#b42318') . ';' .
        '}';

        wp_add_inline_style('ale-front', $inline);
    }

    private function get_featured_event() {
        return new WP_Query([
            'post_type'      => 'ale_evento',
            'post_status'    => 'publish',
            'posts_per_page' => 10,
            'meta_key'       => '_ale_inicio_data',
            'orderby'        => [
                'meta_value' => 'ASC',
                'date'       => 'DESC',
            ],
            'order'          => 'ASC',
            'meta_query'     => [
                [
                    'key'     => '_ale_destaque',
                    'value'   => '1',
                    'compare' => '=',
                ],
            ],
        ]);
    }

    public function render_floating_agenda() {
        if (is_admin()) return;

        $enabled = get_option('ale_enabled', '1');
        if ($enabled !== '1') return;

        $query = $this->get_featured_event();
        if (!$query->have_posts()) return;

        $agenda_url = get_option('ale_agenda_url', home_url('/agenda/'));
        $total = (int) $query->post_count;
        ?>
        <div class="ale-floating" id="aleFloating">
            <button class="ale-tab" type="button" aria-controls="alePanel" aria-expanded="false">
                <span>EVENTOS</span><span class="ale-calendar-icon" aria-hidden="true"><?php echo $this->calendar_icon_svg(); ?></span>
            </button>

            <aside class="ale-panel" id="alePanel" aria-hidden="true">
                <button class="ale-close" type="button" aria-label="Fechar agenda">×</button>

                <div class="ale-panel-head">
                    <span class="ale-head-icon"><?php echo $this->calendar_icon_svg(); ?></span>
                    <strong>AGENDA</strong>
                    <a href="<?php echo esc_url($agenda_url); ?>" class="ale-more">VER MAIS</a>
                </div>

                <?php if ($total > 1): ?>
                    <div class="ale-slider-nav">
                        <button type="button" class="ale-slider-prev">‹</button>
                        <span class="ale-slider-counter"><strong class="ale-current-slide">1</strong> / <?php echo esc_html($total); ?></span>
                        <button type="button" class="ale-slider-next">›</button>
                    </div>
                <?php endif; ?>

                <div class="ale-slider">
                    <?php $i = 0; ?>
                    <?php while ($query->have_posts()): $query->the_post();
                        $i++;
                        $id = get_the_ID();
                        $date = get_post_meta($id, '_ale_inicio_data', true);
                        $end = get_post_meta($id, '_ale_fim_data', true);
                        $local = get_post_meta($id, '_ale_local', true);
                        $external_link = get_post_meta($id, '_ale_link', true);
                        $terms = get_the_terms($id, 'ale_categoria');
                        $cat = ($terms && !is_wp_error($terms)) ? $terms[0]->name : 'Evento';
                        $excerpt = get_the_excerpt() ?: wp_trim_words(wp_strip_all_tags(get_the_content()), 28);
                    ?>
                        <article class="ale-card ale-slide<?php echo $i === 1 ? ' is-active' : ''; ?>" data-slide="<?php echo esc_attr($i - 1); ?>">
                            <?php if (has_post_thumbnail()): ?>
                                <div class="ale-image">
                                    <?php the_post_thumbnail('large'); ?>
                                    <span class="ale-badge"><?php echo esc_html($cat); ?></span>
                                </div>
                            <?php endif; ?>

                            <div class="ale-card-body">
                                <h3><?php echo esc_html(get_the_title()); ?></h3>
                                <p><?php echo esc_html($excerpt); ?></p>

                                <?php if ($local): ?>
                                    <div class="ale-location"><b>Local:</b> <?php echo esc_html($local); ?></div>
                                <?php endif; ?>

                                <div class="ale-start">
                                    <span>Início:</span>
                                    <strong><?php echo esc_html($this->format_date($date)); ?></strong>
                                    <?php if ($end): ?><span class="ale-end-date">• Até <?php echo esc_html($this->format_date($end)); ?></span><?php endif; ?>
                                </div>

                                <div class="ale-card-actions">
                                    <button type="button"
                                            class="ale-read ale-open-modal"
                                            data-template="ale-modal-event-home-<?php echo esc_attr($id); ?>">
                                        CONTINUAR LENDO <span>＋</span>
                                    </button>

                                    <?php if ($external_link): ?>
                                        <a class="ale-external" href="<?php echo esc_url($external_link); ?>" target="_blank" rel="noopener">
                                            ACESSAR LINK DO EVENTO ↗
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <?php echo $this->render_event_modal_template($id, 'home'); ?>
                        </article>
                    <?php endwhile; wp_reset_postdata(); ?>
                </div>

                <?php if ($total > 1): ?>
                    <div class="ale-slider-dots">
                        <?php for ($d = 0; $d < $total; $d++): ?>
                            <button type="button" class="ale-slider-dot<?php echo $d === 0 ? ' is-active' : ''; ?>" data-slide="<?php echo esc_attr($d); ?>"></button>
                        <?php endfor; ?>
                    </div>
                <?php endif; ?>
            </aside>
        </div>

        <div class="ale-modal" id="aleEventModal" aria-hidden="true">
            <div class="ale-modal-backdrop" data-ale-close-modal></div>
            <div class="ale-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="aleModalTitle">
                <button type="button" class="ale-modal-close" data-ale-close-modal aria-label="Fechar">×</button>
                <div class="ale-modal-content"></div>
            </div>
        </div>
        <?php
    }

    private function render_event_modal_template($id, $context = 'agenda') {
        $start       = get_post_meta($id, '_ale_inicio_data', true);
        $start_time  = get_post_meta($id, '_ale_inicio_hora', true);
        $end         = get_post_meta($id, '_ale_fim_data', true);
        $end_time    = get_post_meta($id, '_ale_fim_hora', true);
        $local       = get_post_meta($id, '_ale_local', true);
        $external    = get_post_meta($id, '_ale_link', true);
        $content     = apply_filters('the_content', get_post_field('post_content', $id));
        $template_id = 'ale-modal-event-' . $context . '-' . $id;

        ob_start();
        ?>
        <template id="<?php echo esc_attr($template_id); ?>">
            <div class="ale-modal-event-data">
                <h2><?php echo esc_html(get_the_title($id)); ?></h2>

                <div class="ale-modal-meta">
                    <?php if ($start): ?>
                        <div><b>Início:</b> <?php echo esc_html($this->format_date($start)); ?><?php echo $start_time ? ' às ' . esc_html($start_time) : ''; ?></div>
                    <?php endif; ?>

                    <?php if ($end): ?>
                        <div><b>Encerramento:</b> <?php echo esc_html($this->format_date($end)); ?><?php echo $end_time ? ' às ' . esc_html($end_time) : ''; ?></div>
                    <?php endif; ?>

                    <?php if ($local): ?>
                        <div><b>Local:</b> <?php echo esc_html($local); ?></div>
                    <?php endif; ?>
                </div>

                <div class="ale-modal-description">
                    <?php echo wp_kses_post($content); ?>
                </div>

                <?php if ($external): ?>
                    <div class="ale-modal-actions">
                        <a href="<?php echo esc_url($external); ?>" target="_blank" rel="noopener" class="ale-modal-external">
                            Acessar link do evento ↗
                        </a>
                    </div>
                <?php endif; ?>
            </div>
        </template>
        <?php
        return ob_get_clean();
    }

    private function format_date($date) {
        if (!$date) return '';
        $dt = DateTime::createFromFormat('Y-m-d', $date);
        return $dt ? $dt->format('d/m/Y') : $date;
    }

    private function event_status($start, $end) {
        $now = current_time('Y-m-d');
        if ($end && $end < $now) return 'Encerrado';
        if ($start && $start > $now) return 'Evento futuro';
        return 'Acontecendo';
    }

    public function agenda_shortcode($atts) {
        $atts = shortcode_atts([
            'quantidade' => 20,
        ], $atts);

        $query = new WP_Query([
            'post_type' => 'ale_evento',
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'meta_key' => '_ale_inicio_data',
            'orderby' => 'meta_value',
            'order' => 'DESC',
        ]);

        ob_start();
        ?>
        <section class="ale-agenda-page">
            <?php
            $agenda_header_style = get_option('ale_agenda_header_style', 'flat');
            $agenda_header_class = $agenda_header_style === 'balloon'
                ? 'ale-agenda-style-balloon'
                : 'ale-agenda-style-flat';
            ?>
            <div class="ale-agenda-intro <?php echo esc_attr($agenda_header_class); ?>">
                <div>
                    <h2><?php echo esc_html(get_option('ale_agenda_title', 'Agenda')); ?></h2>
                    <div class="ale-agenda-description">
                        <?php
                        $agenda_intro = get_option('ale_agenda_intro', null);

                        if ($agenda_intro === null) {
                            $agenda_intro = 'Shows, teatros, exposições, cursos, festas e muito mais! Navegue por nossa agenda e confira os próximos eventos.';
                        }

                        if (trim((string) $agenda_intro) !== '') {
                            echo wp_kses_post(wpautop($agenda_intro));
                        }
                        ?>
                    </div>
                </div>
            </div>

            <div class="ale-search-box">
                <div class="ale-search-grid">
                    <label>Palavra-chave
                        <input type="search" class="ale-filter-text" placeholder="Buscar evento">
                    </label>
                    <label>Categoria
                        <select class="ale-filter-category">
                            <option value="">Todas</option>
                            <?php
                            $cats = get_terms([
                                'taxonomy'   => 'ale_categoria',
                                'hide_empty' => false,
                                'orderby'    => 'name',
                                'order'      => 'ASC',
                            ]);
                            if (!is_wp_error($cats)) {
                                foreach ($cats as $cat) {
                                    echo '<option value="'.esc_attr(strtolower($cat->name)).'">'.esc_html($cat->name).'</option>';
                                }
                            }
                            ?>
                        </select>
                    </label>
                    <label>Data inicial
                        <input type="date" class="ale-filter-start">
                    </label>
                    <label>Data final
                        <input type="date" class="ale-filter-end">
                    </label>
                </div>
            </div>

            <div class="ale-filter-actions">
                <span class="ale-filter-count" aria-live="polite"></span>
                <button type="button" class="ale-filter-clear">Limpar filtros</button>
            </div>

            <div class="ale-events-list">
            <?php if ($query->have_posts()): ?>
                <?php while ($query->have_posts()): $query->the_post();
                    $id = get_the_ID();
                    $start = get_post_meta($id, '_ale_inicio_data', true);
                    $start_time = get_post_meta($id, '_ale_inicio_hora', true);
                    $end = get_post_meta($id, '_ale_fim_data', true);
                    $end_time = get_post_meta($id, '_ale_fim_hora', true);
                    $local = get_post_meta($id, '_ale_local', true);
                    $external_link = get_post_meta($id, '_ale_link', true);
                    $terms = get_the_terms($id, 'ale_categoria');
                    $cat = ($terms && !is_wp_error($terms)) ? $terms[0]->name : 'Evento';
                    $status = $this->event_status($start, $end);
                    $status_class = 'ale-status-future';

                    if ($status === 'Encerrado') {
                        $status_class = 'ale-status-closed';
                    } elseif ($status === 'Acontecendo') {
                        $status_class = 'ale-status-ongoing';
                    }

                    $excerpt = get_the_excerpt() ?: wp_trim_words(wp_strip_all_tags(get_the_content()), 35);
                ?>
                <?php
                    $search_text = implode(' ', [
                        get_the_title(),
                        wp_strip_all_tags(get_the_content()),
                        $excerpt,
                        $cat,
                        $local,
                    ]);
                ?>
                <article class="ale-list-item"
                         data-search="<?php echo esc_attr($search_text); ?>"
                         data-category="<?php echo esc_attr($cat); ?>"
                         data-start="<?php echo esc_attr($start); ?>"
                         data-end="<?php echo esc_attr($end ?: $start); ?>">
                    <div class="ale-list-image<?php echo has_post_thumbnail() ? '' : ' ale-list-image-empty'; ?>">
                        <?php if (has_post_thumbnail()):
                            $full_image = wp_get_attachment_image_url(get_post_thumbnail_id($id), 'full');
                        ?>
                            <button type="button"
                                    class="ale-image-expand"
                                    data-image="<?php echo esc_url($full_image); ?>"
                                    data-alt="<?php echo esc_attr(get_the_title()); ?>"
                                    aria-label="Ampliar imagem de <?php echo esc_attr(get_the_title()); ?>">
                                <?php the_post_thumbnail('medium'); ?>
                                <span class="ale-image-expand-icon" aria-hidden="true">↗</span>
                            </button>
                        <?php endif; ?>
                        <div class="ale-date-tile">
                            <b><?php echo esc_html($start ? date_i18n('d', strtotime($start)) : ''); ?></b>
                            <span><?php echo esc_html($start ? strtoupper(date_i18n('M', strtotime($start))) : ''); ?></span>
                        </div>
                    </div>
                    <div class="ale-list-content">
                        <div class="ale-list-top">
                            <h3><?php echo esc_html(get_the_title()); ?></h3>
                            <span class="ale-status <?php echo esc_attr($status_class); ?>"><?php echo esc_html($status); ?></span>
                        </div>
                        <p><?php echo esc_html($excerpt); ?></p>
                        <div class="ale-meta-row">
                            <span>◷ <b>Início:</b> <?php echo esc_html($this->format_date($start)); ?> <?php echo esc_html($start_time); ?></span>
                            <span>◷ <b>Encerramento:</b> <?php echo esc_html($this->format_date($end)); ?> <?php echo esc_html($end_time); ?></span>
                            <span>● <b>Categoria:</b> <?php echo esc_html($cat); ?></span>
                            <?php if ($local): ?><span>⌖ <b>Local:</b> <?php echo esc_html($local); ?></span><?php endif; ?>
                        </div>

                        <div class="ale-list-actions">
                            <button type="button"
                                    class="ale-list-details ale-open-modal"
                                    data-template="ale-modal-event-agenda-<?php echo esc_attr($id); ?>">
                                Ver detalhes
                            </button>

                            <?php if ($external_link): ?>
                                <a class="ale-list-external" href="<?php echo esc_url($external_link); ?>" target="_blank" rel="noopener">
                                    Acessar link do evento ↗
                                </a>
                            <?php endif; ?>
                        </div>

                        <?php echo $this->render_event_modal_template($id, 'agenda'); ?>
                    </div>
                </article>
                <?php endwhile; wp_reset_postdata(); ?>
                <p class="ale-no-results" hidden>Nenhum evento encontrado.</p>
            <?php else: ?>
                <p>Nenhum evento cadastrado.</p>
            <?php endif; ?>
            </div>

            <nav class="ale-pagination" aria-label="Paginação de eventos" hidden></nav>

            <div class="ale-image-lightbox" id="aleImageLightbox" aria-hidden="true">
                <div class="ale-image-lightbox-backdrop" data-ale-close-image></div>
                <div class="ale-image-lightbox-dialog" role="dialog" aria-modal="true" aria-label="Imagem ampliada">
                    <button type="button" class="ale-image-lightbox-close" data-ale-close-image aria-label="Fechar">×</button>
                    <img src="" alt="" class="ale-image-lightbox-img">
                </div>
            </div>

            <div class="ale-modal" id="aleAgendaModal" aria-hidden="true">
                <div class="ale-modal-backdrop" data-ale-close-modal></div>
                <div class="ale-modal-dialog" role="dialog" aria-modal="true">
                    <button type="button" class="ale-modal-close" data-ale-close-modal aria-label="Fechar">×</button>
                    <div class="ale-modal-content"></div>
                </div>
            </div>
        </section>
        <?php
        return ob_get_clean();
    }


    public function custom_add_event_menu() {
        remove_submenu_page(
            'edit.php?post_type=ale_evento',
            'post-new.php?post_type=ale_evento'
        );

        add_submenu_page(
            'edit.php?post_type=ale_evento',
            'Adicionar evento',
            'Adicionar evento',
            'edit_ale_eventos',
            'ale-add-event',
            [$this, 'custom_add_event_page']
        );
    }

    public function redirect_core_new_event() {
        if (!is_admin()) return;

        $post_type = isset($_GET['post_type']) ? sanitize_key($_GET['post_type']) : '';
        if ($post_type === 'ale_evento') {
            wp_safe_redirect(admin_url('edit.php?post_type=ale_evento&page=ale-add-event'));
            exit;
        }
    }


    public function redirect_core_edit_event() {
        if (!is_admin()) return;

        $post_id = isset($_GET['post']) ? absint($_GET['post']) : 0;
        $action  = isset($_GET['action']) ? sanitize_key($_GET['action']) : '';

        if (!$post_id || $action !== 'edit') return;

        $post = get_post($post_id);
        if (!$post || $post->post_type !== 'ale_evento') return;

        wp_safe_redirect(
            add_query_arg(
                [
                    'post_type' => 'ale_evento',
                    'page'      => 'ale-add-event',
                    'event_id'  => $post_id,
                ],
                admin_url('edit.php')
            )
        );
        exit;
    }

    public function admin_media_assets($hook) {
        if (!isset($_GET['post_type']) || $_GET['post_type'] !== 'ale_evento') return;

        if (isset($_GET['page']) && $_GET['page'] === 'ale-add-event') {
            wp_enqueue_media();
        }
    }



    public function admin_notices() {
        if (!is_admin()) return;

        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (!$screen || $screen->post_type !== 'ale_evento') return;

        if (isset($_GET['ale_repeated'])) {
            $count = absint($_GET['ale_repeated']);

            if ($count > 0) {
                echo '<div class="notice notice-success is-dismissible"><p>' .
                    esc_html(sprintf('%d evento(s) repetido(s) criado(s) com sucesso.', $count)) .
                '</p></div>';
            }
        }
    }

    public function event_row_actions($actions, $post) {
        if (!$post || $post->post_type !== 'ale_evento') {
            return $actions;
        }

        if (!current_user_can('edit_post', $post->ID)) {
            return $actions;
        }

        $duplicate_url = wp_nonce_url(
            admin_url('admin.php?action=ale_duplicate_event&post=' . $post->ID),
            'ale_duplicate_event_' . $post->ID
        );

        $actions['ale_duplicate'] = '<a href="' . esc_url($duplicate_url) . '">Duplicar</a>';

        return $actions;
    }

    private function duplicate_event_post($source_id, $title_suffix = ' (Cópia)') {
        $source = get_post($source_id);

        if (!$source || $source->post_type !== 'ale_evento') {
            return new WP_Error('ale_invalid_event', 'Evento não encontrado.');
        }

        $new_id = wp_insert_post([
            'post_type'      => 'ale_evento',
            'post_status'    => current_user_can('publish_ale_eventos') ? 'publish' : 'pending',
            'post_title'     => $source->post_title . $title_suffix,
            'post_content'   => $source->post_content,
            'post_excerpt'   => $source->post_excerpt,
            'post_author'    => get_current_user_id(),
            'menu_order'     => $source->menu_order,
            'comment_status' => $source->comment_status,
            'ping_status'    => $source->ping_status,
        ], true);

        if (is_wp_error($new_id)) {
            return $new_id;
        }

        // Copia todos os metadados do evento.
        $all_meta = get_post_meta($source_id);
        foreach ($all_meta as $meta_key => $values) {
            // A thumbnail é tratada separadamente abaixo.
            if ($meta_key === '_thumbnail_id') {
                continue;
            }

            delete_post_meta($new_id, $meta_key);

            foreach ($values as $value) {
                add_post_meta($new_id, $meta_key, maybe_unserialize($value));
            }
        }

        // Copia todas as taxonomias associadas ao tipo de evento.
        $taxonomies = get_object_taxonomies('ale_evento');
        foreach ($taxonomies as $taxonomy) {
            $term_ids = wp_get_object_terms($source_id, $taxonomy, ['fields' => 'ids']);

            if (!is_wp_error($term_ids)) {
                wp_set_object_terms($new_id, array_map('intval', $term_ids), $taxonomy);
            }
        }

        // Copia a imagem destacada.
        $thumbnail_id = get_post_thumbnail_id($source_id);
        if ($thumbnail_id) {
            set_post_thumbnail($new_id, $thumbnail_id);
        }

        return $new_id;
    }

    public function handle_duplicate_event() {
        $source_id = isset($_GET['post']) ? absint($_GET['post']) : 0;

        if (!$source_id || !current_user_can('edit_post', $source_id)) {
            wp_die('Você não tem permissão para duplicar este evento.');
        }

        check_admin_referer('ale_duplicate_event_' . $source_id);

        $new_id = $this->duplicate_event_post($source_id, ' (Cópia)');

        if (is_wp_error($new_id)) {
            wp_die(esc_html($new_id->get_error_message()));
        }

        wp_safe_redirect(
            add_query_arg(
                [
                    'post_type' => 'ale_evento',
                    'page'      => 'ale-add-event',
                    'event_id'  => $new_id,
                    'duplicated'=> '1',
                ],
                admin_url('edit.php')
            )
        );
        exit;
    }

    private function shift_event_date($date, $frequency, $step) {
        if (!$date) return '';

        try {
            $dt = new DateTime($date);

            if ($frequency === 'weekly') {
                $dt->modify('+' . $step . ' week');
            } elseif ($frequency === 'monthly') {
                $original_day = (int) $dt->format('d');
                $dt->modify('first day of +' . $step . ' month');
                $last_day = (int) $dt->format('t');
                $dt->setDate(
                    (int) $dt->format('Y'),
                    (int) $dt->format('m'),
                    min($original_day, $last_day)
                );
            } elseif ($frequency === 'yearly') {
                $month = (int) $dt->format('m');
                $day   = (int) $dt->format('d');
                $year  = (int) $dt->format('Y') + $step;

                // Ajusta 29/02 para 28/02 quando o ano não é bissexto.
                if ($month === 2 && $day === 29 && !checkdate(2, 29, $year)) {
                    $day = 28;
                }

                $dt->setDate($year, $month, $day);
            }

            return $dt->format('Y-m-d');
        } catch (Exception $e) {
            return $date;
        }
    }


    private function normalize_custom_date($raw_date) {
        $raw_date = trim((string) $raw_date);
        if ($raw_date === '') return '';

        $formats = ['Y-m-d', 'd/m/Y', 'd-m-Y'];

        foreach ($formats as $format) {
            $dt = DateTime::createFromFormat($format, $raw_date);

            if ($dt && $dt->format($format) === $raw_date) {
                return $dt->format('Y-m-d');
            }
        }

        return '';
    }

    private function create_repeated_events_custom_dates($source_id, $dates_text) {
        $start = get_post_meta($source_id, '_ale_inicio_data', true);
        $end   = get_post_meta($source_id, '_ale_fim_data', true);

        $duration_days = 0;

        if ($start && $end) {
            try {
                $start_dt = new DateTime($start);
                $end_dt   = new DateTime($end);
                $duration_days = max(0, (int) $start_dt->diff($end_dt)->format('%r%a'));
            } catch (Exception $e) {
                $duration_days = 0;
            }
        }

        $lines = preg_split('/\r\n|\r|\n|,|;/', (string) $dates_text);
        $dates = [];

        foreach ($lines as $line) {
            $normalized = $this->normalize_custom_date($line);

            if ($normalized && !in_array($normalized, $dates, true)) {
                $dates[] = $normalized;
            }

            if (count($dates) >= 24) {
                break;
            }
        }

        $created = [];

        foreach ($dates as $custom_start) {
            $new_id = $this->duplicate_event_post($source_id, '');

            if (is_wp_error($new_id)) {
                continue;
            }

            update_post_meta($new_id, '_ale_inicio_data', $custom_start);

            if ($end) {
                try {
                    $custom_end = new DateTime($custom_start);

                    if ($duration_days > 0) {
                        $custom_end->modify('+' . $duration_days . ' day');
                    }

                    update_post_meta($new_id, '_ale_fim_data', $custom_end->format('Y-m-d'));
                } catch (Exception $e) {
                    update_post_meta($new_id, '_ale_fim_data', $custom_start);
                }
            }

            $created[] = $new_id;
        }

        return $created;
    }

    private function create_repeated_events($source_id, $frequency, $quantity) {
        $quantity = max(1, min(24, absint($quantity)));

        $start = get_post_meta($source_id, '_ale_inicio_data', true);
        $end   = get_post_meta($source_id, '_ale_fim_data', true);

        $created = [];

        for ($i = 1; $i <= $quantity; $i++) {
            $new_id = $this->duplicate_event_post($source_id, '');

            if (is_wp_error($new_id)) {
                continue;
            }

            update_post_meta($new_id, '_ale_inicio_data', $this->shift_event_date($start, $frequency, $i));

            if ($end) {
                update_post_meta($new_id, '_ale_fim_data', $this->shift_event_date($end, $frequency, $i));
            }

            $created[] = $new_id;
        }

        return $created;
    }

    public function custom_add_event_page() {
        if (!current_user_can('edit_ale_eventos')) {
            wp_die('Você não tem permissão para cadastrar eventos.');
        }

        $event_id = isset($_GET['event_id']) ? absint($_GET['event_id']) : 0;
        $is_edit  = $event_id > 0;
        $event    = $is_edit ? get_post($event_id) : null;

        if ($is_edit) {
            if (!$event || $event->post_type !== 'ale_evento') {
                wp_die('Evento não encontrado.');
            }

            if (!current_user_can('edit_post', $event_id)) {
                wp_die('Você não tem permissão para editar este evento.');
            }
        }

        $error = '';

        // Valores padrão / valores atuais
        $current_title       = $is_edit ? $event->post_title : '';
        $current_description = $is_edit ? $event->post_content : '';
        $current_start       = $is_edit ? get_post_meta($event_id, '_ale_inicio_data', true) : '';
        $current_start_time  = $is_edit ? get_post_meta($event_id, '_ale_inicio_hora', true) : '';
        $current_end         = $is_edit ? get_post_meta($event_id, '_ale_fim_data', true) : '';
        $current_end_time    = $is_edit ? get_post_meta($event_id, '_ale_fim_hora', true) : '';
        $current_local       = $is_edit ? get_post_meta($event_id, '_ale_local', true) : '';
        $current_link        = $is_edit ? get_post_meta($event_id, '_ale_link', true) : '';
        $current_featured    = $is_edit ? get_post_meta($event_id, '_ale_destaque', true) : '1';
        $current_image_id    = $is_edit ? get_post_thumbnail_id($event_id) : 0;

        $current_category_id = 0;
        if ($is_edit) {
            $current_terms = wp_get_object_terms($event_id, 'ale_categoria');
            if (!is_wp_error($current_terms) && !empty($current_terms)) {
                $current_category_id = (int) $current_terms[0]->term_id;
            }
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ale_custom_event_nonce'])) {
            if (!wp_verify_nonce($_POST['ale_custom_event_nonce'], 'ale_custom_add_event')) {
                $error = 'Falha de segurança. Atualize a página e tente novamente.';
            } else {
                $posted_event_id = isset($_POST['ale_event_id']) ? absint($_POST['ale_event_id']) : 0;
                $is_edit_posted  = $posted_event_id > 0;

                if ($is_edit_posted && get_post_type($posted_event_id) !== 'ale_evento') {
                    wp_die('Evento não encontrado.');
                }

                if ($is_edit_posted && !current_user_can('edit_post', $posted_event_id)) {
                    wp_die('Você não tem permissão para editar este evento.');
                }

                $title           = isset($_POST['ale_titulo']) ? sanitize_text_field($_POST['ale_titulo']) : '';
                $description     = isset($_POST['ale_descricao']) ? wp_kses_post($_POST['ale_descricao']) : '';
                $category        = isset($_POST['ale_categoria_id']) ? absint($_POST['ale_categoria_id']) : 0;
                $custom_category = isset($_POST['ale_categoria_custom']) ? sanitize_text_field($_POST['ale_categoria_custom']) : '';
                $start           = isset($_POST['ale_inicio_data']) ? sanitize_text_field($_POST['ale_inicio_data']) : '';
                $start_time      = isset($_POST['ale_inicio_hora']) ? sanitize_text_field($_POST['ale_inicio_hora']) : '';
                $end             = isset($_POST['ale_fim_data']) ? sanitize_text_field($_POST['ale_fim_data']) : '';
                $end_time        = isset($_POST['ale_fim_hora']) ? sanitize_text_field($_POST['ale_fim_hora']) : '';
                $local           = isset($_POST['ale_local']) ? sanitize_text_field($_POST['ale_local']) : '';
                $link            = isset($_POST['ale_link']) ? esc_url_raw($_POST['ale_link']) : '';
                $image_id        = isset($_POST['ale_imagem_id']) ? absint($_POST['ale_imagem_id']) : 0;
                if ($image_id && (get_post_type($image_id) !== 'attachment' || !wp_attachment_is_image($image_id))) {
                    $image_id = 0;
                }
                $featured        = isset($_POST['ale_destaque']) ? '1' : '0';
                $repeat_enabled  = isset($_POST['ale_repetir_evento']) ? '1' : '0';
                $repeat_frequency = isset($_POST['ale_repeat_frequency']) ? sanitize_key($_POST['ale_repeat_frequency']) : '';
                $repeat_quantity  = isset($_POST['ale_repeat_quantity']) ? absint($_POST['ale_repeat_quantity']) : 0;
                $repeat_custom_dates = isset($_POST['ale_repeat_custom_dates']) ? sanitize_textarea_field($_POST['ale_repeat_custom_dates']) : '';

                // Mantém os dados digitados em caso de erro
                $current_title       = $title;
                $current_description = $description;
                $current_start       = $start;
                $current_start_time  = $start_time;
                $current_end         = $end;
                $current_end_time    = $end_time;
                $current_local       = $local;
                $current_link        = $link;
                $current_featured    = $featured;
                $current_image_id    = $image_id;
                $current_category_id = $category;

                if (!$title) {
                    $error = 'Informe o título do evento.';
                } elseif (!$start) {
                    $error = 'Informe a data de início.';
                } elseif (!$end) {
                    $error = 'Informe a data de encerramento.';
                } else {
                    $can_publish = $is_edit_posted
                        ? current_user_can('publish_ale_evento', $posted_event_id)
                        : current_user_can('publish_ale_eventos');

                    $post_data = [
                        'post_type'    => 'ale_evento',
                        'post_status'  => $can_publish ? 'publish' : 'pending',
                        'post_title'   => $title,
                        'post_content' => $description,
                        'post_excerpt' => wp_trim_words(wp_strip_all_tags($description), 35),
                    ];

                    if ($is_edit_posted) {
                        $post_data['ID'] = $posted_event_id;
                        $saved_id = wp_update_post($post_data, true);
                    } else {
                        $saved_id = wp_insert_post($post_data, true);
                    }

                    if (is_wp_error($saved_id)) {
                        $error = $saved_id->get_error_message();
                    } else {
                        update_post_meta($saved_id, '_ale_inicio_data', $start);
                        update_post_meta($saved_id, '_ale_inicio_hora', $start_time);
                        update_post_meta($saved_id, '_ale_fim_data', $end);
                        update_post_meta($saved_id, '_ale_fim_hora', $end_time);
                        update_post_meta($saved_id, '_ale_local', $local);
                        update_post_meta($saved_id, '_ale_link', $link);
                        update_post_meta($saved_id, '_ale_destaque', $featured);

                        if ($category) {
                            $selected_term = get_term($category, 'ale_categoria');

                            if (
                                $selected_term &&
                                !is_wp_error($selected_term) &&
                                strtolower($selected_term->name) === 'outros' &&
                                $custom_category !== ''
                            ) {
                                $existing_custom = term_exists($custom_category, 'ale_categoria');

                                if ($existing_custom) {
                                    $custom_term_id = is_array($existing_custom)
                                        ? (int) $existing_custom['term_id']
                                        : (int) $existing_custom;
                                } else {
                                    $created_custom = wp_insert_term($custom_category, 'ale_categoria');
                                    $custom_term_id = !is_wp_error($created_custom)
                                        ? (int) $created_custom['term_id']
                                        : 0;
                                }

                                if ($custom_term_id) {
                                    wp_set_object_terms($saved_id, [$custom_term_id], 'ale_categoria');
                                } else {
                                    wp_set_object_terms($saved_id, [$category], 'ale_categoria');
                                }
                            } else {
                                wp_set_object_terms($saved_id, [$category], 'ale_categoria');
                            }
                        } else {
                            wp_set_object_terms($saved_id, [], 'ale_categoria');
                        }

                        if ($image_id) {
                            set_post_thumbnail($saved_id, $image_id);
                        } else {
                            delete_post_thumbnail($saved_id);
                        }

                        $repeated_ids = [];

                        if ($repeat_enabled === '1') {
                            if (
                                in_array($repeat_frequency, ['weekly', 'monthly', 'yearly'], true) &&
                                $repeat_quantity > 0
                            ) {
                                $repeated_ids = $this->create_repeated_events(
                                    $saved_id,
                                    $repeat_frequency,
                                    min(24, $repeat_quantity)
                                );
                            } elseif (
                                $repeat_frequency === 'custom' &&
                                trim($repeat_custom_dates) !== ''
                            ) {
                                $repeated_ids = $this->create_repeated_events_custom_dates(
                                    $saved_id,
                                    $repeat_custom_dates
                                );
                            }
                        }

                        wp_safe_redirect(
                            add_query_arg(
                                [
                                    'post_type'   => 'ale_evento',
                                    $is_edit_posted ? 'ale_updated' : 'ale_created' => '1',
                                    'ale_repeated' => count($repeated_ids),
                                ],
                                admin_url('edit.php')
                            )
                        );
                        exit;
                    }
                }
            }
        }

        $categories = get_terms([
            'taxonomy'   => 'ale_categoria',
            'hide_empty' => false,
        ]);

        $image_preview = $current_image_id ? wp_get_attachment_image_url($current_image_id, 'medium') : '';
        ?>
        <div class="wrap ale-custom-add-wrap">
            <div class="ale-admin-title-row">
                <h1><?php echo $is_edit ? 'Editar evento' : 'Adicionar novo evento'; ?></h1>

                <?php if ($is_edit): ?>
                    <a class="button"
                       href="<?php echo esc_url(wp_nonce_url(
                           admin_url('admin.php?action=ale_duplicate_event&post=' . $event_id),
                           'ale_duplicate_event_' . $event_id
                       )); ?>">
                        Duplicar evento
                    </a>
                <?php endif; ?>
            </div>

            <?php if (isset($_GET['duplicated'])): ?>
                <div class="notice notice-success is-dismissible">
                    <p>Evento duplicado. Esta é a nova cópia; faça as alterações necessárias e clique em “Atualizar evento”.</p>
                </div>
            <?php endif; ?>

            <?php if ($error): ?>
                <div class="notice notice-error"><p><?php echo esc_html($error); ?></p></div>
            <?php endif; ?>

            <form method="post" class="ale-custom-event-form">
                <?php wp_nonce_field('ale_custom_add_event', 'ale_custom_event_nonce'); ?>
                <input type="hidden" name="ale_event_id" value="<?php echo esc_attr($event_id); ?>">

                <div class="ale-custom-card">
                    <div class="ale-custom-field ale-full">
                        <label for="ale_titulo"><strong>Título</strong></label>
                        <input type="text"
                               name="ale_titulo"
                               id="ale_titulo"
                               class="regular-text"
                               value="<?php echo esc_attr($current_title); ?>"
                               required>
                    </div>

                    <div class="ale-custom-grid">
                        <div class="ale-custom-field">
                            <label for="ale_categoria_id"><strong>Categoria</strong></label>
                            <select name="ale_categoria_id" id="ale_categoria_id">
                                <option value="">Selecione</option>
                                <?php
                                if (!is_wp_error($categories)) {
                                    foreach ($categories as $cat) {
                                        printf(
                                            '<option value="%d" data-name="%s" %s>%s</option>',
                                            (int) $cat->term_id,
                                            esc_attr(strtolower($cat->name)),
                                            selected($current_category_id, (int) $cat->term_id, false),
                                            esc_html($cat->name)
                                        );
                                    }
                                }
                                ?>
                            </select>

                            <div id="ale_categoria_custom_wrap" style="display:none;margin-top:10px;">
                                <label for="ale_categoria_custom"><strong>Digite sua categoria</strong></label>
                                <input type="text"
                                       name="ale_categoria_custom"
                                       id="ale_categoria_custom"
                                       placeholder="Ex.: Feira, Workshop, Cinema, Seminário">
                                <p class="description">Ao salvar, essa categoria será criada e ficará disponível nos próximos eventos.</p>
                            </div>

                            <p class="description">
                                Selecione “Outros” para usar uma categoria personalizada.
                            </p>
                        </div>

                        <div class="ale-custom-field">
                            <label><strong>Imagem destacada</strong></label>
                            <input type="hidden" name="ale_imagem_id" id="ale_imagem_id" value="<?php echo esc_attr($current_image_id); ?>">

                            <div id="ale_imagem_preview" class="ale-image-preview">
                                <?php if ($image_preview): ?>
                                    <img src="<?php echo esc_url($image_preview); ?>" alt="">
                                <?php else: ?>
                                    <span>Nenhuma imagem selecionada</span>
                                <?php endif; ?>
                            </div>

                            <button type="button" class="button" id="ale_selecionar_imagem">Selecionar imagem</button>
                            <button type="button"
                                    class="button"
                                    id="ale_remover_imagem"
                                    <?php echo $current_image_id ? '' : 'style="display:none;"'; ?>>
                                Remover
                            </button>
                        </div>
                    </div>

                    <div class="ale-custom-grid ale-four">
                        <div class="ale-custom-field">
                            <label for="ale_inicio_data"><strong>Início</strong></label>
                            <input type="date" name="ale_inicio_data" id="ale_inicio_data" value="<?php echo esc_attr($current_start); ?>" required>
                        </div>

                        <div class="ale-custom-field">
                            <label for="ale_inicio_hora"><strong>Hora inicial</strong></label>
                            <input type="time" name="ale_inicio_hora" id="ale_inicio_hora" value="<?php echo esc_attr($current_start_time); ?>">
                        </div>

                        <div class="ale-custom-field">
                            <label for="ale_fim_data"><strong>Encerramento</strong></label>
                            <input type="date" name="ale_fim_data" id="ale_fim_data" value="<?php echo esc_attr($current_end); ?>" required>
                        </div>

                        <div class="ale-custom-field">
                            <label for="ale_fim_hora"><strong>Hora final</strong></label>
                            <input type="time" name="ale_fim_hora" id="ale_fim_hora" value="<?php echo esc_attr($current_end_time); ?>">
                        </div>
                    </div>

                    <div class="ale-custom-grid">
                        <div class="ale-custom-field">
                            <label for="ale_local"><strong>Local</strong></label>
                            <input type="text" name="ale_local" id="ale_local" class="regular-text" value="<?php echo esc_attr($current_local); ?>">
                        </div>

                        <div class="ale-custom-field">
                            <label for="ale_link"><strong>Link externo / inscrição</strong></label>
                            <input type="url" name="ale_link" id="ale_link" class="regular-text" placeholder="https://" value="<?php echo esc_attr($current_link); ?>">
                        </div>
                    </div>

                    <div class="ale-custom-field ale-full">
                        <label for="ale_descricao"><strong>Descrição</strong></label>
                        <?php
                        wp_editor($current_description, 'ale_descricao', [
                            'textarea_name' => 'ale_descricao',
                            'media_buttons' => false,
                            'textarea_rows' => 9,
                            'teeny'         => false,
                        ]);
                        ?>
                    </div>

                    <div class="ale-repeat-box">
                        <div class="ale-repeat-head">
                            <label>
                                <input type="checkbox" name="ale_repetir_evento" id="ale_repetir_evento" value="1">
                                <strong>Repetir evento</strong>
                            </label>
                            <p>Cria cópias completas deste evento e altera apenas as datas.</p>
                        </div>

                        <div class="ale-repeat-options" id="ale_repeat_options" style="display:none;">
                            <div class="ale-custom-field">
                                <label for="ale_repeat_frequency"><strong>Frequência</strong></label>
                                <select name="ale_repeat_frequency" id="ale_repeat_frequency">
                                    <option value="weekly">Semanalmente</option>
                                    <option value="monthly">Mensalmente</option>
                                    <option value="yearly">Anualmente</option>
                                    <option value="custom">Datas específicas</option>
                                </select>
                            </div>

                            <div class="ale-custom-field" id="ale_repeat_quantity_wrap">
                                <label for="ale_repeat_quantity"><strong>Quantidade de repetições</strong></label>
                                <input type="number"
                                       name="ale_repeat_quantity"
                                       id="ale_repeat_quantity"
                                       min="1"
                                       max="24"
                                       value="1">
                                <p class="description">Ex.: 12 cria 12 novos eventos além deste.</p>
                            </div>

                            <div class="ale-custom-field ale-repeat-custom-dates" id="ale_repeat_custom_dates_wrap" style="display:none;">
                                <label for="ale_repeat_custom_dates"><strong>Datas específicas</strong></label>
                                <textarea
                                    name="ale_repeat_custom_dates"
                                    id="ale_repeat_custom_dates"
                                    rows="6"
                                    placeholder="15/09/2026&#10;20/10/2026&#10;05/12/2026"></textarea>
                                <p class="description">
                                    Digite uma data por linha. Aceita <strong>DD/MM/AAAA</strong> ou <strong>AAAA-MM-DD</strong>.
                                    O encerramento será calculado mantendo a mesma duração do evento original.
                                    Máximo de 24 datas.
                                </p>
                            </div>
                        </div>
                    </div>

                    <div class="ale-highlight-box">
                        <label>
                            <input type="checkbox"
                                   name="ale_destaque"
                                   value="1"
                                   <?php checked($current_featured, '1'); ?>>
                            <strong>Exibir como destaque na página inicial / agenda lateral</strong>
                        </label>
                    </div>

                    <p class="submit">
                        <button type="submit" class="button button-primary button-large">
                            <?php echo $is_edit ? 'Atualizar evento' : 'Publicar evento'; ?>
                        </button>

                        <?php if ($is_edit): ?>
                            <a href="<?php echo esc_url(admin_url('edit.php?post_type=ale_evento')); ?>" class="button button-large">
                                Cancelar
                            </a>
                        <?php endif; ?>
                    </p>
                </div>
            </form>
        </div>

        <style>
            .ale-custom-add-wrap{max-width:1050px}
            .ale-custom-card{background:#fff;border:1px solid #dcdcde;padding:24px;margin-top:18px}
            .ale-custom-grid{display:grid;grid-template-columns:1fr 1fr;gap:22px;margin-bottom:22px}
            .ale-custom-grid.ale-four{grid-template-columns:repeat(4,1fr)}
            .ale-custom-field{display:flex;flex-direction:column;gap:7px}
            .ale-custom-field input[type=text],
            .ale-custom-field input[type=url],
            .ale-custom-field input[type=date],
            .ale-custom-field input[type=time],
            .ale-custom-field select{width:100%;max-width:none;min-height:40px}
            .ale-full{margin-bottom:22px}
            .ale-image-preview{width:260px;max-width:100%;height:145px;border:1px dashed #b7bcc2;background:#f6f7f7;display:flex;align-items:center;justify-content:center;margin-bottom:8px;overflow:hidden}
            .ale-image-preview img{width:100%;height:100%;object-fit:cover}
            .ale-highlight-box{margin-top:24px;padding:16px 18px;border-left:4px solid #2271b1;background:#f0f6fc}
            .ale-admin-title-row{display:flex;align-items:center;justify-content:space-between;gap:16px}
            .ale-repeat-box{margin-top:24px;padding:18px;border:1px solid #dcdcde;border-radius:8px;background:#fafafa}
            .ale-repeat-head p{margin:6px 0 0;color:#646970}
            .ale-repeat-options{display:grid;grid-template-columns:1fr 1fr;gap:18px;margin-top:16px;padding-top:16px;border-top:1px solid #e2e4e7}
            .ale-repeat-custom-dates{grid-column:1 / -1}
            .ale-repeat-custom-dates textarea{width:100%;min-height:130px;font-family:monospace}
            @media(max-width:900px){
                .ale-custom-grid,.ale-custom-grid.ale-four{grid-template-columns:1fr}
            }
        </style>

        <script>
        jQuery(function($){
            let frame;

            function aleToggleCustomCategory(){
                const selected = $('#ale_categoria_id option:selected').data('name');
                if (selected === 'outros') {
                    $('#ale_categoria_custom_wrap').slideDown(120);
                } else {
                    $('#ale_categoria_custom_wrap').slideUp(120);
                    $('#ale_categoria_custom').val('');
                }
            }

            $('#ale_categoria_id').on('change', aleToggleCustomCategory);
            aleToggleCustomCategory();

            function aleToggleRepeatType(){
                const frequency = $('#ale_repeat_frequency').val();

                if (frequency === 'custom') {
                    $('#ale_repeat_quantity_wrap').hide();
                    $('#ale_repeat_custom_dates_wrap').show();
                } else {
                    $('#ale_repeat_quantity_wrap').show();
                    $('#ale_repeat_custom_dates_wrap').hide();
                }
            }

            function aleToggleRepeatOptions(){
                if ($('#ale_repetir_evento').is(':checked')) {
                    $('#ale_repeat_options').slideDown(120);
                    aleToggleRepeatType();
                } else {
                    $('#ale_repeat_options').slideUp(120);
                }
            }

            $('#ale_repetir_evento').on('change', aleToggleRepeatOptions);
            $('#ale_repeat_frequency').on('change', aleToggleRepeatType);
            aleToggleRepeatOptions();
            aleToggleRepeatType();

            $('#ale_selecionar_imagem').on('click', function(e){
                e.preventDefault();

                if (frame) {
                    frame.open();
                    return;
                }

                frame = wp.media({
                    title: 'Selecionar imagem do evento',
                    button: { text: 'Usar esta imagem' },
                    multiple: false
                });

                frame.on('select', function(){
                    const attachment = frame.state().get('selection').first().toJSON();
                    $('#ale_imagem_id').val(attachment.id);
                    $('#ale_imagem_preview').empty().append($('<img alt="">').attr('src', attachment.url));
                    $('#ale_remover_imagem').show();
                });

                frame.open();
            });

            $('#ale_remover_imagem').on('click', function(e){
                e.preventDefault();
                $('#ale_imagem_id').val('');
                $('#ale_imagem_preview').html('<span>Nenhuma imagem selecionada</span>');
                $(this).hide();
            });
        });
        </script>
        <?php
    }


    public function handle_reset_settings() {
        if (!current_user_can('manage_options')) {
            wp_die('Você não tem permissão para alterar estas configurações.');
        }

        check_admin_referer('ale_reset_settings_action', 'ale_reset_settings_nonce');

        $defaults = [
            'ale_enabled' => '1',
            'ale_agenda_url' => home_url('/agenda/'),
            'ale_agenda_title' => 'Agenda',
            'ale_agenda_header_style' => 'flat',
            'ale_agenda_intro' => 'Shows, teatros, exposições, cursos, festas e muito mais! Navegue por nossa agenda e confira os próximos eventos.',
            'ale_color_event_bg' => '#ffffff',
            'ale_color_agenda_bg' => '#edf5fc',
            'ale_color_text' => '#1f2937',
            'ale_color_agenda_title' => '#1f2937',
            'ale_color_agenda_intro_text' => '#475467',
            'ale_color_details_bg' => '#ffffff',
            'ale_color_details_text' => '#26303a',
            'ale_color_external_bg' => '#0b66b2',
            'ale_color_external_text' => '#ffffff',
            'ale_color_status_ongoing_bg' => '#e8f7ee',
            'ale_color_status_ongoing_text' => '#18794e',
            'ale_color_status_future_bg' => '#eaf3ff',
            'ale_color_status_future_text' => '#175cd3',
            'ale_color_status_closed_bg' => '#fff0ec',
            'ale_color_status_closed_text' => '#b42318',
        ];

        foreach ($defaults as $option => $value) {
            update_option($option, $value);
        }

        wp_safe_redirect(
            add_query_arg(
                [
                    'post_type' => 'ale_evento',
                    'page'      => 'ale-config',
                    'ale_reset' => '1',
                ],
                admin_url('edit.php')
            )
        );
        exit;
    }

    public function settings_menu() {
        add_submenu_page(
            'edit.php?post_type=ale_evento',
            'Configurações da Agenda',
            'Configurações',
            'manage_options',
            'ale-config',
            [$this, 'settings_page']
        );
    }

    public function register_settings() {
        register_setting('ale_settings', 'ale_enabled', [
            'sanitize_callback' => function($v){ return $v === '1' ? '1' : '0'; }
        ]);
        register_setting('ale_settings', 'ale_agenda_url', [
            'sanitize_callback' => 'esc_url_raw'
        ]);
        register_setting('ale_settings', 'ale_agenda_intro', [
            'sanitize_callback' => 'wp_kses_post'
        ]);
        register_setting('ale_settings', 'ale_agenda_title', [
            'sanitize_callback' => 'sanitize_text_field'
        ]);
        register_setting('ale_settings', 'ale_agenda_header_style', [
            'sanitize_callback' => [$this, 'sanitize_agenda_header_style']
        ]);
        register_setting('ale_settings', 'ale_color_agenda_title', [
            'sanitize_callback' => 'sanitize_hex_color'
        ]);
        register_setting('ale_settings', 'ale_color_agenda_intro_text', [
            'sanitize_callback' => 'sanitize_hex_color'
        ]);
        register_setting('ale_settings', 'ale_color_details_bg', [
            'sanitize_callback' => 'sanitize_hex_color'
        ]);
        register_setting('ale_settings', 'ale_color_details_text', [
            'sanitize_callback' => 'sanitize_hex_color'
        ]);
        register_setting('ale_settings', 'ale_color_external_bg', [
            'sanitize_callback' => 'sanitize_hex_color'
        ]);
        register_setting('ale_settings', 'ale_color_external_text', [
            'sanitize_callback' => 'sanitize_hex_color'
        ]);
        register_setting('ale_settings', 'ale_color_event_bg', [
            'sanitize_callback' => 'sanitize_hex_color'
        ]);
        register_setting('ale_settings', 'ale_color_agenda_bg', [
            'sanitize_callback' => 'sanitize_hex_color'
        ]);
        register_setting('ale_settings', 'ale_color_text', [
            'sanitize_callback' => 'sanitize_hex_color'
        ]);
        register_setting('ale_settings', 'ale_color_status_ongoing_bg', [
            'sanitize_callback' => 'sanitize_hex_color'
        ]);
        register_setting('ale_settings', 'ale_color_status_ongoing_text', [
            'sanitize_callback' => 'sanitize_hex_color'
        ]);
        register_setting('ale_settings', 'ale_color_status_future_bg', [
            'sanitize_callback' => 'sanitize_hex_color'
        ]);
        register_setting('ale_settings', 'ale_color_status_future_text', [
            'sanitize_callback' => 'sanitize_hex_color'
        ]);
        register_setting('ale_settings', 'ale_color_status_closed_bg', [
            'sanitize_callback' => 'sanitize_hex_color'
        ]);
        register_setting('ale_settings', 'ale_color_status_closed_text', [
            'sanitize_callback' => 'sanitize_hex_color'
        ]);
    }

    public function settings_page() {
        ?>
        <div class="wrap">
            <h1>Configurações da Agenda</h1>

            <?php if (isset($_GET['ale_reset'])): ?>
                <div class="notice notice-success is-dismissible">
                    <p>Configurações restauradas para os valores padrão.</p>
                </div>
            <?php endif; ?>
            <form method="post" action="options.php">
                <?php settings_fields('ale_settings'); ?>
                <table class="form-table">
                    <tr>
                        <th scope="row">Agenda lateral</th>
                        <td>
                            <label>
                                <input type="checkbox" name="ale_enabled" value="1" <?php checked(get_option('ale_enabled','1'), '1'); ?>>
                                Exibir a aba “EVENTOS” no site
                            </label>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="ale_agenda_url">Página “Ver mais”</label></th>
                        <td>
                            <input type="url" class="regular-text" id="ale_agenda_url" name="ale_agenda_url"
                                   value="<?php echo esc_attr(get_option('ale_agenda_url', home_url('/agenda/'))); ?>">
                            <p class="description">Crie uma página com o shortcode <code>[agenda_eventos]</code> e informe a URL aqui.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="ale_agenda_title">Título da agenda</label></th>
                        <td>
                            <input
                                type="text"
                                class="regular-text"
                                id="ale_agenda_title"
                                name="ale_agenda_title"
                                value="<?php echo esc_attr(get_option('ale_agenda_title', 'Agenda')); ?>"
                                placeholder="Agenda">
                            <p class="description">
                                Altere o título exibido no topo da página. Ex.: Agenda, Agenda de Eventos, Próximos Eventos.
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="ale_agenda_header_style">Formato do cabeçalho da Agenda</label></th>
                        <td>
                            <?php $agenda_header_style = get_option('ale_agenda_header_style', 'flat'); ?>
                            <select id="ale_agenda_header_style" name="ale_agenda_header_style">
                                <option value="flat" <?php selected($agenda_header_style, 'flat'); ?>>
                                    Simples / sem balão
                                </option>
                                <option value="balloon" <?php selected($agenda_header_style, 'balloon'); ?>>
                                    Balão / cartão
                                </option>
                            </select>
                            <p class="description">
                                Altera somente a área do título “Agenda” e o texto abaixo. Os filtros permanecem no formato simples.
                                <br><strong>Formato atual:</strong>
                                <?php echo $agenda_header_style === 'balloon' ? 'Balão / cartão' : 'Simples / sem balão'; ?>
                            </p>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row"><label for="ale_agenda_intro">Texto abaixo de “Agenda”</label></th>
                        <td>
                            <textarea
                                class="large-text"
                                rows="5"
                                id="ale_agenda_intro"
                                name="ale_agenda_intro"><?php echo esc_textarea(get_option(
                                    'ale_agenda_intro',
                                    'Shows, teatros, exposições, cursos, festas e muito mais! Navegue por nossa agenda e confira os próximos eventos.'
                                )); ?></textarea>
                            <p class="description">
                                Este texto aparece no topo da página que usa o shortcode <code>[agenda_eventos]</code>.
                            </p>
                        </td>
                    </tr>

                </table>

                <div class="ale-customization-section">
                    <button type="button"
                            class="button button-secondary ale-toggle-customization"
                            id="aleToggleCustomization"
                            aria-expanded="false"
                            aria-controls="aleCustomizationPanel">
                        Personalizar cores
                    </button>

                    <div class="ale-customization-panel"
                         id="aleCustomizationPanel"
                         hidden>
                        <div class="ale-customization-heading">
                            <div>
                                <h2>Personalização de cores</h2>
                                <p class="description">
                                    Use a paleta ou digite o hexadecimal. Exemplo: <code>#0B66B2</code>.
                                </p>
                            </div>
                        </div>

                        <?php
                        $ale_color_sections = [
                            'Agenda' => [
                                'ale_color_agenda_bg' => [
                                    'label' => 'Background da Agenda',
                                    'default' => '#edf5fc'
                                ],
                                'ale_color_agenda_title' => [
                                    'label' => 'Título da Agenda',
                                    'default' => '#1f2937'
                                ],
                                'ale_color_agenda_intro_text' => [
                                    'label' => 'Texto abaixo da Agenda',
                                    'default' => '#475467'
                                ],
                            ],

                            'Eventos' => [
                                'ale_color_event_bg' => [
                                    'label' => 'Background dos eventos',
                                    'default' => '#ffffff'
                                ],
                                'ale_color_text' => [
                                    'label' => 'Texto dos eventos',
                                    'default' => '#1f2937'
                                ],
                            ],

                            'Status dos eventos' => [
                                'ale_color_status_ongoing_bg' => [
                                    'label' => 'Acontecendo - fundo',
                                    'default' => '#e8f7ee'
                                ],
                                'ale_color_status_ongoing_text' => [
                                    'label' => 'Acontecendo - letra',
                                    'default' => '#18794e'
                                ],
                                'ale_color_status_future_bg' => [
                                    'label' => 'Evento futuro - fundo',
                                    'default' => '#eaf3ff'
                                ],
                                'ale_color_status_future_text' => [
                                    'label' => 'Evento futuro - letra',
                                    'default' => '#175cd3'
                                ],
                                'ale_color_status_closed_bg' => [
                                    'label' => 'Encerrado - fundo',
                                    'default' => '#fff0ec'
                                ],
                                'ale_color_status_closed_text' => [
                                    'label' => 'Encerrado - letra',
                                    'default' => '#b42318'
                                ],
                            ],

                            'Botões dos eventos' => [
                                'ale_color_details_bg' => [
                                    'label' => 'Ver detalhes - fundo',
                                    'default' => '#ffffff'
                                ],
                                'ale_color_details_text' => [
                                    'label' => 'Ver detalhes - letra',
                                    'default' => '#26303a'
                                ],
                                'ale_color_external_bg' => [
                                    'label' => 'Acessar link - fundo',
                                    'default' => '#0b66b2'
                                ],
                                'ale_color_external_text' => [
                                    'label' => 'Acessar link - letra',
                                    'default' => '#ffffff'
                                ],
                            ],
                        ];
                        ?>

                        <div class="ale-color-sections">
                            <?php foreach ($ale_color_sections as $section_title => $section_fields): ?>
                                <section class="ale-color-section">
                                    <div class="ale-color-section-title">
                                        <h3><?php echo esc_html($section_title); ?></h3>
                                    </div>

                                    <div class="ale-color-grid">
                                        <?php foreach ($section_fields as $field_name => $field_data):
                                            $field_value = get_option($field_name, $field_data['default']);
                                            $field_value = sanitize_hex_color($field_value);

                                            if (!$field_value) {
                                                $field_value = $field_data['default'];
                                            }
                                        ?>
                                            <div class="ale-color-item">
                                                <label for="<?php echo esc_attr($field_name); ?>">
                                                    <?php echo esc_html($field_data['label']); ?>
                                                </label>

                                                <div class="ale-color-setting">
                                                    <input
                                                        type="color"
                                                        class="ale-color-picker"
                                                        data-target="<?php echo esc_attr($field_name); ?>"
                                                        value="<?php echo esc_attr($field_value); ?>">

                                                    <input
                                                        type="text"
                                                        class="regular-text ale-color-hex"
                                                        id="<?php echo esc_attr($field_name); ?>"
                                                        name="<?php echo esc_attr($field_name); ?>"
                                                        value="<?php echo esc_attr($field_value); ?>"
                                                        maxlength="7"
                                                        placeholder="#000000">
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </section>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
                </table>
                <?php submit_button(); ?>
            </form>

            <hr style="margin:28px 0;">

            <div class="ale-reset-settings-box">
                <h2>Restaurar configurações padrão</h2>
                <p>
                    Isso restaura o título, texto da agenda e todas as cores para os valores originais do plugin.
                    Os eventos cadastrados não serão apagados.
                </p>

                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"
                      onsubmit="return confirm('Deseja realmente restaurar as configurações padrão do plugin?');">
                    <input type="hidden" name="action" value="ale_reset_settings">
                    <?php wp_nonce_field('ale_reset_settings_action', 'ale_reset_settings_nonce'); ?>

                    <button type="submit" class="button ale-reset-settings-button">
                        Restaurar configurações padrão
                    </button>
                </form>
            </div>
        </div>

        <style>
            .ale-color-setting{
                display:flex;
                align-items:center;
                gap:10px;
            }
            .ale-color-setting input[type="color"]{
                width:48px;
                height:38px;
                padding:2px;
                border:1px solid #c3c4c7;
                border-radius:5px;
                background:#fff;
                cursor:pointer;
            }
            .ale-color-setting .ale-color-hex{
                max-width:130px;
                text-transform:uppercase;
            }
            .ale-customization-section{
                margin:24px 0;
            }
            .ale-toggle-customization{
                min-height:40px;
                padding:0 18px !important;
                font-weight:600;
            }
            .ale-customization-panel{
                margin-top:16px;
                padding:20px;
                border:1px solid #dcdcde;
                border-radius:8px;
                background:#fff;
            }
            .ale-customization-panel[hidden]{
                display:none !important;
            }
            .ale-customization-panel h2{
                margin-top:0;
            }
            .ale-customization-heading{
                display:flex;
                align-items:flex-start;
                justify-content:space-between;
                gap:16px;
                margin-bottom:18px;
                padding-bottom:14px;
                border-bottom:1px solid #e2e4e7;
            }
            .ale-customization-heading h2{
                margin:0 0 5px;
            }
            .ale-color-sections{
                display:grid;
                grid-template-columns:1fr 1fr;
                gap:18px;
                align-items:start;
            }
            .ale-color-section{
                border:1px solid #dfe3e8;
                border-radius:10px;
                background:#f9fafb;
                overflow:hidden;
            }
            .ale-color-section-title{
                padding:13px 16px;
                background:#f0f3f6;
                border-bottom:1px solid #dfe3e8;
            }
            .ale-color-section-title h3{
                margin:0;
                font-size:14px;
                color:#1d2327;
            }
            .ale-color-grid{
                display:grid;
                grid-template-columns:1fr 1fr;
                gap:14px;
                padding:16px;
            }
            .ale-color-item{
                min-width:0;
            }
            .ale-color-item label{
                display:block;
                margin-bottom:7px;
                font-size:12px;
                line-height:1.35;
                font-weight:600;
                color:#3c434a;
            }
            .ale-color-setting{
                display:grid;
                grid-template-columns:46px minmax(0,1fr);
                gap:8px;
                align-items:center;
            }
            .ale-color-setting input[type="color"]{
                width:46px;
                height:38px;
            }
            .ale-color-setting .ale-color-hex{
                width:100%;
                max-width:none;
                min-width:0;
            }
            @media(max-width:1100px){
                .ale-color-sections{
                    grid-template-columns:1fr;
                }
            }
            @media(max-width:782px){
                .ale-color-grid{
                    grid-template-columns:1fr;
                }
            }
            .ale-reset-settings-box{
                max-width:760px;
                padding:18px 20px;
                border:1px solid #f0c5c1;
                border-left:4px solid #b42318;
                background:#fff7f6;
            }
            .ale-reset-settings-box h2{
                margin-top:0;
            }
            .ale-reset-settings-button{
                border-color:#b42318 !important;
                color:#b42318 !important;
                background:#fff !important;
                font-weight:600;
            }
            .ale-reset-settings-button:hover{
                border-color:#8f1d14 !important;
                color:#fff !important;
                background:#b42318 !important;
            }
        </style>

        <script>
        document.addEventListener('DOMContentLoaded', function(){
            const toggleButton = document.getElementById('aleToggleCustomization');
            const customizationPanel = document.getElementById('aleCustomizationPanel');

            if (toggleButton && customizationPanel) {
                toggleButton.addEventListener('click', function(){
                    const isOpen = !customizationPanel.hasAttribute('hidden');

                    if (isOpen) {
                        customizationPanel.setAttribute('hidden', '');
                        toggleButton.setAttribute('aria-expanded', 'false');
                        toggleButton.textContent = 'Personalizar cores';
                    } else {
                        customizationPanel.removeAttribute('hidden');
                        toggleButton.setAttribute('aria-expanded', 'true');
                        toggleButton.textContent = 'Ocultar personalização';
                    }
                });
            }

            document.querySelectorAll('.ale-color-picker').forEach(function(picker){
                const target = document.getElementById(picker.dataset.target);
                if (!target) return;

                picker.addEventListener('input', function(){
                    target.value = picker.value.toUpperCase();
                });

                target.addEventListener('input', function(){
                    let value = target.value.trim();

                    if (/^#[0-9a-fA-F]{6}$/.test(value)) {
                        picker.value = value;
                    }
                });
            });
        });
        </script>
        <?php
    }
}

new ALE_Plugin();
