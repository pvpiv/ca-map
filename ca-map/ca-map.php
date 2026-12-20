<?php
/*
Plugin Name: CA Map
Description: Pokémon GO Community Ambassador map ([ca_map]) with Campfire meetups, plus a login portal ([ca_portal]) where each community edits its own profile, photos and bios.
Version: 1.0.0
Author: pvpiv
Plugin URI: https://github.com/pvpiv/ca-map
License: MIT
*/

if (!defined('ABSPATH')) exit;

class CA_Map {
    const OPT = 'camap_communities';
    const SET = 'camap_settings';
    const COOKIE = 'camap_sess';
    const MAX_FAILS = 8;
    const MAX_UPLOAD = 64 * 1024 * 1024;
    const EV_OPT = 'camap_events';
    const EV_TTL = 5 * MINUTE_IN_SECONDS;

    private $msg = '';
    private $err = '';

    public function __construct() {
        register_activation_hook(__FILE__, [$this, 'activate']);
        add_shortcode('ca_map', [$this, 'shortcode_map']);
        add_shortcode('ca_portal', [$this, 'shortcode_portal']);
        add_action('init', [$this, 'handle_post']);
        add_action('admin_menu', [$this, 'admin_menu']);
        add_action('camap_refresh_events', [$this, 'refresh_events']);
        add_action('template_redirect', [$this, 'short_link'], 1);
        add_action('template_redirect', function () {
            if (!$this->is_ca_page()) return;
            if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE', true);
            nocache_headers();
        }, 0);
        add_filter('template_include', fn($t) => $this->settings()['layout'] && $this->is_ca_page() ? __DIR__ . '/templates/ca-page.php' : $t, 99);
        add_action('wp_head', [$this, 'share_meta'], 1);
        add_filter('oembed_response_data', function ($d) { unset($d['author_name'], $d['author_url']); return $d; });
        add_action('rest_api_init', function () {
            register_rest_route('camap/v1', '/events', ['methods' => 'GET', 'callback' => [$this, 'rest_events'], 'permission_callback' => '__return_true']);
        });
    }

    /* ---------- Campfire events (via cmpf-tools.de, cached) ---------- */

    private function shows_events($c) {
        return ($c['events'] ?? true) !== false && preg_match('/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/', $c['cmpf_tracker_url'] ?? '');
    }

    private function live_events($sync) {
        $ev = get_option(self::EV_OPT, ['t' => 0, 'list' => []]);
        $age = time() - $ev['t'];
        if ($sync && $age > 6 * self::EV_TTL) $ev = $this->refresh_events();
        elseif ($age > self::EV_TTL && !wp_next_scheduled('camap_refresh_events')) wp_schedule_single_event(time(), 'camap_refresh_events');
        $all = $this->all();
        $now = time();
        return array_values(array_filter($ev['list'], fn($e) => $e['end'] > $now && isset($all[$e['club']]) && $this->shows_events($all[$e['club']])));
    }

    public function rest_events() {
        $r = new WP_REST_Response($this->live_events(true));
        $r->header('Cache-Control', 'public, max-age=60');
        return $r;
    }

    /* Club UUID from a Campfire share link (base64 deep_link_sub1), a club web URL, or a bare UUID. */
    private function campfire_id($v) {
        $uuid = '/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/i';
        parse_str((string) parse_url($v, PHP_URL_QUERY), $q);
        if (!empty($q['deep_link_sub1'])) $v .= ' ' . base64_decode(strtr($q['deep_link_sub1'], ' ', '+'));
        return preg_match($uuid, $v, $m) ? strtolower($m[0]) : '';
    }

    private function norm_url($k, $v) {
        if ($v === '') return '';
        $base = ['instagram' => 'https://instagram.com/', 'tiktok' => 'https://www.tiktok.com/@', 'youtube' => 'https://www.youtube.com/@', 'linktree' => 'https://linktr.ee/', 'facebook' => 'https://facebook.com/'];
        $handle = isset($base[$k]) && preg_match('/^(@?)([\w.\-]+)$/', $v, $m) && ($m[1] === '@' || !preg_match('/\.[a-z]{2,6}$/i', $m[2]));
        if ($handle) return esc_url_raw($base[$k] . $m[2]);
        if (!preg_match('#^https?://#i', $v)) $v = 'https://' . ltrim($v, '/');
        return esc_url_raw($v, ['http', 'https']);
    }

    /* slug => short link. Unset shorts default to the town name when nobody else uses it. */
    private function shorts() {
        $all = $this->all();
        $used = array_fill_keys(array_keys($all), true);
        foreach ($all as $c) if (!empty($c['short'])) $used[$c['short']] = true;
        $towns = array_count_values(array_map(fn($c) => sanitize_title($c['town'] ?? ''), $all));
        $out = [];
        foreach ($all as $slug => $c) {
            $t = sanitize_title($c['town'] ?? '');
            $out[$slug] = $c['short'] ?? (($t !== '' && $towns[$t] === 1 && empty($used[$t]) && !get_page_by_path($t)) ? $t : $slug);
        }
        return $out;
    }

    /* Returns an error string, or '' after setting $all[$slug]['short']. */
    private function set_short(&$all, $slug, $raw) {
        $short = sanitize_title($raw);
        if ($short === '' || $short === ($this->shorts()[$slug] ?? '')) return '';
        $taken = in_array($short, array_diff_key($this->shorts(), [$slug => 1]), true) || (isset($all[$short]) && $short !== $slug);
        if ($taken || get_page_by_path($short) || get_page_by_path($short, OBJECT, 'post')) return 'Club link "' . $short . '" is already used, kept the old one.';
        $all[$slug]['short'] = $short;
        return '';
    }

    /* Link-preview tags (Discord, iMessage, etc.) for the map page, per club when ?club= is set. */
    public function share_meta() {
        if (!is_singular() || !has_shortcode((string) get_post_field('post_content', get_queried_object_id()), 'ca_map')) return;
        remove_action('wp_head', 'wp_oembed_add_discovery_links');
        $all = $this->all();
        $slug = sanitize_title(wp_unslash($_GET['club'] ?? ''));
        $c = $all[$slug] ?? null;
        $site = get_bloginfo('name');
        if ($c) {
            $title = $c['club'];
            $desc = trim($c['town'] . (!empty($c['county']) ? ', ' . $c['county'] . ' County' : '') . ' · Pokémon GO community. ' . mb_substr((string) ($c['description'] ?? ''), 0, 160));
            $img = ($c['logo_url'] ?? '') ?: ($c['photo_url'] ?? '');
            $url = home_url('/' . ($this->shorts()[$slug] ?? $slug));
        } else {
            $set = $this->settings();
            $title = $set['title'];
            $desc = count($all) . ' Pokémon GO communities' . ($set['area'] ? ' across ' . $set['area'] : '') . ', with ambassadors and upcoming Campfire meetups.';
            $img = '';
            $url = get_permalink();
        }
        echo '<meta property="og:type" content="website">' . "\n";
        echo '<meta property="og:site_name" content="' . esc_attr($site) . '">' . "\n";
        echo '<meta property="og:title" content="' . esc_attr($title) . '">' . "\n";
        echo '<meta property="og:description" content="' . esc_attr($desc) . '">' . "\n";
        echo '<meta property="og:url" content="' . esc_url($url) . '">' . "\n";
        if ($img) echo '<meta property="og:image" content="' . esc_url($img) . '">' . "\n";
        echo '<meta name="theme-color" content="' . esc_attr(sanitize_hex_color($this->settings()['accent']) ?: '#e63946') . '">' . "\n";
    }

    public function short_link() {
        if (!is_404()) return;
        $p = strtolower(trim((string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/'));
        if ($p === '' || strpos($p, '/') !== false) return;
        foreach ($this->shorts() as $slug => $short) {
            if ($p !== $slug && $p !== $short) continue;
            wp_safe_redirect(add_query_arg('club', $slug, get_option('ca_map_page', home_url('/map/'))), 302);
            exit;
        }
    }

    public function refresh_events() {
        $ev = get_option(self::EV_OPT, ['t' => 0, 'list' => []]);
        if (get_transient('camap_ev_lock')) return $ev;
        set_transient('camap_ev_lock', 1, MINUTE_IN_SECONDS);
        $ev = ['t' => time(), 'list' => $this->fetch_events($ev['list'])];
        update_option(self::EV_OPT, $ev, false);
        delete_transient('camap_ev_lock');
        return $ev;
    }

    private function fetch_events($old) {
        $reqs = [];
        foreach ($this->all() as $slug => $c) {
            if (!$this->shows_events($c)) continue;
            preg_match('/[0-9a-f]{8}-[0-9a-f-]{27}/', $c['cmpf_tracker_url'], $m);
            $reqs[$slug] = ['url' => 'https://cmpf-tools.de/api/clubs/' . $m[0] . '/events?upcoming=true', 'type' => 'GET'];
        }
        if (class_exists('\WpOrg\Requests\Requests')) {
            $res = \WpOrg\Requests\Requests::request_multiple($reqs, ['timeout' => 15]);
        } else {
            $res = [];
            foreach ($reqs as $slug => $q) {
                $r = wp_remote_get($q['url'], ['timeout' => 15]);
                $res[$slug] = is_wp_error($r) ? null : (object) ['status_code' => wp_remote_retrieve_response_code($r), 'body' => wp_remote_retrieve_body($r)];
            }
        }
        $now = time();
        $out = [];
        foreach ($reqs as $slug => $q) {
            $r = $res[$slug] ?? null;
            $code = is_object($r) ? (int) ($r->status_code ?? 0) : 0;
            if ($code === 404) continue;
            $rows = $code === 200 ? json_decode($r->body, true) : null;
            if (!is_array($rows)) {
                foreach ($old as $e) if ($e['club'] === $slug) $out[] = $e;
                continue;
            }
            foreach ($rows as $e) {
                $start = strtotime($e['time'] ?? '');
                if (!$start || !isset($e['lat'], $e['long'])) continue;
                $end = strtotime($e['end_time'] ?? '') ?: $start + 2 * HOUR_IN_SECONDS;
                if ($end <= $now) continue;
                $out[] = [
                    'id' => sanitize_key($e['id'] ?? ''),
                    'club' => $slug,
                    'name' => mb_substr(sanitize_text_field($e['name'] ?? 'Meetup'), 0, 120),
                    'address' => mb_substr(sanitize_text_field($e['address'] ?? ''), 0, 160),
                    'lat' => round((float) $e['lat'], 6),
                    'lng' => round((float) $e['long'], 6),
                    'img' => esc_url_raw($e['cover_photo_url'] ?? ''),
                    'url' => esc_url_raw($e['url'] ?? ''),
                    'start' => $start,
                    'end' => $end,
                    'ca' => !empty($e['created_by_community_ambassador']),
                ];
            }
        }
        usort($out, fn($a, $b) => $a['start'] - $b['start']);
        return $out;
    }

    /* ---------- data ---------- */

    public function activate() {
        if (!is_array(get_option(self::OPT))) add_option(self::OPT, [], '', false);
    }

    private function is_ca_page() {
        $post = is_singular() ? (string) get_post_field('post_content', get_queried_object_id()) : '';
        return has_shortcode($post, 'ca_map') || has_shortcode($post, 'ca_portal');
    }

    private function settings() {
        $s = get_option(self::SET, []);
        return array_merge([
            'title' => 'Pokémon GO Communities Map',
            'area' => '',
            'regions' => '',
            'center' => '',
            'zoom' => 9,
            'bounds' => '',
            'accent' => '#e63946',
            'portal' => '/ca-profile/',
            'county_lookup' => 1,
            'layout' => 1,
        ], is_array($s) ? $s : []);
    }

    private function regions() {
        return array_values(array_filter(array_map('trim', explode(',', $this->settings()['regions']))));
    }

    /* [south, west, north, east] or null when the map has no boundary. */
    private function bounds() {
        $b = array_map('floatval', array_filter(array_map('trim', explode(',', $this->settings()['bounds'])), 'strlen'));
        return count($b) === 4 && $b[0] < $b[2] && $b[1] < $b[3] ? $b : null;
    }

    /* [lat, lng] from "lat, lng" when it sits inside the configured bounds, else null. */
    private function parse_ll($v) {
        if (!preg_match('/^(-?\d+(?:\.\d+)?)\s*,\s*(-?\d+(?:\.\d+)?)$/', trim((string) $v), $m)) return null;
        $lat = round((float) $m[1], 6);
        $lng = round((float) $m[2], 6);
        $b = $this->bounds() ?: [-90, -180, 90, 180];
        return $lat >= $b[0] && $lat <= $b[2] && $lng >= $b[1] && $lng <= $b[3] ? [$lat, $lng] : null;
    }

    private function new_password() {
        return wp_generate_password(12, false);
    }

    private function all() {
        $all = get_option(self::OPT, []);
        return is_array($all) ? $all : [];
    }

    private function save($slug, $c) {
        $all = $this->all();
        $c['updated'] = time();
        $all[$slug] = $c;
        update_option(self::OPT, $all, false);
        $this->flush_cache();
    }

    /* ---------- auth (signed session token in a cookie, no PHP sessions) ---------- */

    private function current_slug() {
        if (empty($_COOKIE[self::COOKIE])) return null;
        $token = sanitize_text_field(wp_unslash($_COOKIE[self::COOKIE]));
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) return null;
        $slug = get_transient('camap_s_' . hash('sha256', $token));
        return ($slug && isset($this->all()[$slug])) ? $slug : null;
    }

    private function start_session($slug) {
        $token = bin2hex(random_bytes(32));
        set_transient('camap_s_' . hash('sha256', $token), $slug, 7 * DAY_IN_SECONDS);
        setcookie(self::COOKIE, $token, ['expires' => time() + 7 * DAY_IN_SECONDS, 'path' => COOKIEPATH ?: '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax']);
        $_COOKIE[self::COOKIE] = $token;
    }

    private function end_session() {
        if (!empty($_COOKIE[self::COOKIE])) {
            delete_transient('camap_s_' . hash('sha256', sanitize_text_field(wp_unslash($_COOKIE[self::COOKIE]))));
        }
        setcookie(self::COOKIE, '', ['expires' => time() - 3600, 'path' => COOKIEPATH ?: '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax']);
        unset($_COOKIE[self::COOKIE]);
    }

    private function fail_key() {
        $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
        return 'camap_fail_' . md5($ip);
    }

    /* ---------- form handling ---------- */

    public function handle_post() {
        if (!empty($_COOKIE[self::COOKIE]) || !empty($_POST['camap_action'])) nocache_headers();
        if (empty($_POST['camap_action'])) {
            if ($_SERVER['REQUEST_METHOD'] === 'POST' && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > wp_convert_hr_to_bytes(ini_get('post_max_size'))) {
                $this->err = 'Upload too large (server limit ' . ini_get('post_max_size') . '). Try fewer or smaller photos.';
            }
            return;
        }
        $action = sanitize_key($_POST['camap_action']);

        if ($action === 'login') {
            if (!wp_verify_nonce($_POST['_njn'] ?? '', 'camap_login')) { $this->err = 'Security check failed. Refresh and try again.'; return; }
            $fails = (int) get_transient($this->fail_key());
            if ($fails >= self::MAX_FAILS) { $this->err = 'Too many attempts. Try again in 15 minutes.'; return; }
            $user = strtolower(sanitize_user(wp_unslash($_POST['camap_user'] ?? ''), true));
            $pass = (string) wp_unslash($_POST['camap_pass'] ?? '');
            $all = $this->all();
            if ($user !== '' && isset($all[$user]) && wp_check_password($pass, $all[$user]['pass_hash'])) {
                delete_transient($this->fail_key());
                $this->start_session($user);
            } else {
                set_transient($this->fail_key(), $fails + 1, 15 * MINUTE_IN_SECONDS);
                $this->err = 'Invalid username or password.';
            }
            return;
        }

        $slug = $this->current_slug();
        if (!$slug) return;

        if ($action === 'logout') { $this->end_session(); return; }
        if (!wp_verify_nonce($_POST['_njn'] ?? '', 'camap_edit_' . $slug)) { $this->err = 'Security check failed. Refresh and try again.'; return; }
        $c = $this->all()[$slug];

        if ($action === 'password') {
            $p1 = (string) wp_unslash($_POST['camap_new1'] ?? '');
            $p2 = (string) wp_unslash($_POST['camap_new2'] ?? '');
            if (strlen($p1) < 8) { $this->err = 'Password must be at least 8 characters.'; return; }
            if ($p1 !== $p2) { $this->err = 'Passwords do not match.'; return; }
            $c['pass_hash'] = wp_hash_password($p1);
            $this->save($slug, $c);
            $this->msg = 'Password changed.';
            return;
        }

        if ($action === 'profile') {
            $c['description'] = mb_substr(sanitize_textarea_field(wp_unslash($_POST['description'] ?? '')), 0, 600);
            $c['meetup_spot'] = mb_substr(sanitize_text_field(wp_unslash($_POST['meetup_spot'] ?? '')), 0, 120);
            $ll = trim(sanitize_text_field(wp_unslash($_POST['coords'] ?? '')));
            if ($ll !== '') {
                $p = $this->parse_ll($ll);
                if ($p) {
                    [$lat, $lng] = $p;
                    if ($lat != ($c['lat'] ?? null) || $lng != ($c['lng'] ?? null) || empty($c['county'])) {
                        $c['county'] = $this->county($lat, $lng) ?: ($c['county'] ?? '');
                    }
                    $c['lat'] = $lat;
                    $c['lng'] = $lng;
                } else {
                    $this->err = 'Location must be "latitude, longitude" inside this map\'s area, e.g. 40.636925, -74.266717';
                    return;
                }
            }
            $ev = !empty($_POST['show_events']);
            if ($ev !== (($c['events'] ?? true) !== false)) update_option(self::EV_OPT, ['t' => 0, 'list' => []], false);
            $c['events'] = $ev;
            $cf = trim(wp_unslash($_POST['campfire'] ?? ''));
            if ($cf !== '' && $cf !== ($c['campfire_link'] ?? '')) {
                $id = $this->campfire_id($cf);
                if (!$id) {
                    $this->err = 'Couldn\'t find a Campfire club in that link. In Campfire, open your club, tap Share, and paste that link.';
                    return;
                }
                $c['campfire_link'] = 'https://campfire.onelink.me/eBr8?af_dp=campfire://&af_force_deeplink=true&deep_link_sub1=' . base64_encode('r=clubs&c=' . $id . '&i=true');
                $c['cmpf_tracker_url'] = 'https://cmpf-tools.de/tracker/club/' . $id;
                update_option(self::EV_OPT, ['t' => 0, 'list' => []], false);
            }
            foreach (['instagram', 'facebook', 'discord', 'tiktok', 'youtube', 'linktree', 'other_link'] as $k) {
                $c[$k] = $this->norm_url($k, trim(wp_unslash($_POST[$k] ?? '')));
            }
            foreach (['photo_url' => 'photo_file', 'logo_url' => 'logo_file'] as $field => $file) {
                if (!empty($_POST['remove_' . $field])) $c[$field] = '';
                $url = $this->upload($file);
                if ($url) $c[$field] = $url;
            }
            foreach ($c['people'] as $i => &$p) {
                $p['bio'] = mb_substr(sanitize_textarea_field(wp_unslash($_POST['bio'][$i] ?? $p['bio'])), 0, 2500);
                if (!empty($_POST['remove_person_photo'][$i])) $p['photo'] = '';
                $url = $this->upload('person_photo', $i);
                if ($url) $p['photo'] = $url;
            }
            unset($p);
            $tmp = [$slug => $c] + $this->all();
            $this->err = $this->set_short($tmp, $slug, wp_unslash($_POST['short'] ?? ''));
            $c = $tmp[$slug];
            $this->save($slug, $c);
            if (!$this->err) $this->msg = 'Profile saved. It is live on the map now.';
        }
    }

    private function upload($field, $index = null) {
        if (empty($_FILES[$field])) return '';
        $f = $_FILES[$field];
        if ($index !== null) {
            if (!isset($f['name'][$index])) return '';
            $f = ['name' => $f['name'][$index], 'type' => $f['type'][$index], 'tmp_name' => $f['tmp_name'][$index], 'error' => $f['error'][$index], 'size' => $f['size'][$index]];
        }
        if ($f['error'] === UPLOAD_ERR_NO_FILE) return '';
        if ($f['error'] !== UPLOAD_ERR_OK) { $this->err = 'Upload failed (error ' . (int) $f['error'] . ').'; return ''; }
        if ($f['size'] > self::MAX_UPLOAD) { $this->err = 'Images must be under 64 MB.'; return ''; }
        $check = wp_check_filetype_and_ext($f['tmp_name'], $f['name'], ['jpg|jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp']);
        if (empty($check['type']) || !@getimagesize($f['tmp_name'])) { $this->err = 'Only JPG, PNG or WEBP images are allowed.'; return ''; }

        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        $moved = wp_handle_upload($f, ['test_form' => false, 'mimes' => ['jpg|jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp']]);
        if (!empty($moved['error'])) { $this->err = 'Upload failed: ' . $moved['error']; return ''; }
        $id = wp_insert_attachment(['post_mime_type' => $moved['type'], 'post_title' => sanitize_file_name($f['name']), 'post_status' => 'inherit'], $moved['file']);
        if (is_wp_error($id)) { $this->err = 'Could not save image.'; return ''; }
        wp_update_attachment_metadata($id, wp_generate_attachment_metadata($id, $moved['file']));
        return wp_get_attachment_image_url($id, 'large') ?: $moved['url'];
    }

    /* ---------- shortcodes ---------- */

    public function shortcode_map($atts) {
        $set = $this->settings();
        $atts = shortcode_atts(['portal' => $set['portal']], $atts);
        $page = get_permalink();
        if ($page && get_option('ca_map_page') !== $page) update_option('ca_map_page', $page);
        $data = [];
        $shorts = $this->shorts();
        foreach ($this->all() as $slug => $c) {
            unset($c['pass_hash'], $c['cmpf_tracker_url'], $c['members'], $c['events']);
            $c['slug'] = $slug;
            $c['short'] = $shorts[$slug];
            $c['ambassadors'] = implode('; ', wp_list_pluck($c['people'], 'name'));
            $data[] = $c;
        }
        $html = file_get_contents(__DIR__ . '/map.html');
        $accent = sanitize_hex_color($set['accent']) ?: '#e63946';
        $html = str_replace(
            ['/*PORTAL*/', '/*EVENTS*/', '__STAR__', '__CAMPFIRE__', '__ACCENT__'],
            [esc_url($atts['portal']), esc_url(rest_url('camap/v1/events')), esc_url(plugins_url('assets/ca-star.png', __FILE__)), esc_url(plugins_url('assets/campfire.webp', __FILE__)), $accent],
            $html
        );
        $center = $this->parse_ll($set['center']);
        $cfg = ['regions' => $this->regions(), 'bounds' => $this->bounds(), 'center' => $center ?: [20, 0], 'zoom' => $center ? max(2, min(16, (int) $set['zoom'])) : 2, 'fixed' => (bool) $center];
        $json = fn($v) => wp_json_encode($v, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
        return str_replace(['/*DATA*/[]', '/*EVDATA*/[]', '/*CFG*/{regions:[],bounds:null,center:[20,0],zoom:2}'], [$json($data), $json($this->live_events(false)), $json($cfg)], $html);
    }

    public function shortcode_portal() {
        ob_start();
        echo $this->portal_css();
        echo '<div class="njp">';
        if ($this->msg) echo '<div class="njp-ok">' . esc_html($this->msg) . '</div>';
        if ($this->err) echo '<div class="njp-err">' . esc_html($this->err) . '</div>';

        $slug = $this->current_slug();
        if (!$slug) {
            echo '<h2>Ambassador login</h2><p class="njp-mut">One login per community. Check the ambassador PSA for yours.</p>';
            echo '<form method="post" class="njp-card"><input type="hidden" name="camap_action" value="login">' . wp_nonce_field('camap_login', '_njn', true, false);
            echo '<label>Username<input name="camap_user" autocomplete="username" required></label>';
            echo '<label>Password<input type="password" name="camap_pass" autocomplete="current-password" required></label>';
            echo '<button>Log in</button></form></div>';
            return ob_get_clean();
        }

        $c = $this->all()[$slug];
        $nonce = wp_nonce_field('camap_edit_' . $slug, '_njn', true, false);
        echo '<div class="njp-top"><div><h2>' . esc_html($c['club']) . '</h2><div class="njp-mut">' . esc_html($c['town']) . ' &middot; logged in as <b>' . esc_html($slug) . '</b></div></div>';
        echo '<form method="post"><input type="hidden" name="camap_action" value="logout"><button class="njp-ghost">Log out</button></form></div>';

        echo '<form method="post" enctype="multipart/form-data" class="njp-card" id="njp-profile"><input type="hidden" name="camap_action" value="profile">' . $nonce;
        echo '<div class="njp-savebar"><span>Editing profile</span><button>Save profile</button></div>';
        echo '<h3>Community</h3>';
        echo '<label>About your community<textarea name="description" rows="4" maxlength="600" placeholder="What your group is about, when you usually meet, who it\'s for...">' . esc_textarea($c['description']) . '</textarea></label>';
        echo '<label>Usual meetup spot<input name="meetup_spot" maxlength="120" value="' . esc_attr($c['meetup_spot']) . '" placeholder="e.g. Pier A Park fountain"></label>';
        echo '<label>Campfire club link<input name="campfire" value="' . esc_attr($c['campfire_link'] ?? '') . '" placeholder="Paste your club\'s Share link from Campfire" inputmode="url"><small>Powers the "Join on Campfire" button and your meetups on the map. If you switch clubs, paste the new club\'s Share link, then add it on <a href="https://cmpf-tools.de" target="_blank" rel="noopener">cmpf-tools.de</a> so its meetups show up.</small></label>';
        echo '<label>Club link<input name="short" maxlength="40" value="' . esc_attr($this->shorts()[$slug]) . '" placeholder="e.g. nutley"><small>Your shareable link: camap.com/<b>' . esc_html($this->shorts()[$slug]) . '</b> (letters, numbers, dashes).</small></label>';
        echo '<label>Map pin location (latitude, longitude)<input name="coords" value="' . esc_attr(isset($c['lat'], $c['lng']) ? $c['lat'] . ', ' . $c['lng'] : '') . '" placeholder="e.g. 40.636925, -74.266717" inputmode="decimal"><small>In Google Maps, long-press (phone) or right-click (computer) your meetup spot and copy the numbers shown.</small></label>';
        echo '<label class="njp-check"><input type="checkbox" name="show_events" value="1"' . checked(($c['events'] ?? true) !== false, true, false) . '> Show my Campfire meetups on the map<small>Upcoming meetups from your Campfire club appear as stars (updates every 30 minutes).</small></label>';
        echo '<div class="njp-grid">';
        $ph = ['tiktok' => 'https://www.tiktok.com/@yourgroup', 'youtube' => 'https://www.youtube.com/@yourgroup', 'linktree' => 'https://linktr.ee/yourgroup'];
        foreach (['instagram' => 'Instagram URL', 'facebook' => 'Facebook URL', 'discord' => 'Discord invite', 'tiktok' => 'TikTok URL', 'youtube' => 'YouTube URL', 'linktree' => 'Linktree URL', 'other_link' => 'Website / other'] as $k => $label) {
            echo '<label>' . $label . '<input type="text" inputmode="url" name="' . $k . '" value="' . esc_attr($c[$k] ?? '') . '" placeholder="' . esc_attr($ph[$k] ?? 'https://') . '"></label>';
        }
        echo '</div><div class="njp-grid">';
        echo $this->image_field('Group photo (cover)', 'photo_file', 'remove_photo_url', $c['photo_url']);
        echo $this->image_field('Logo', 'logo_file', 'remove_logo_url', $c['logo_url']);
        echo '</div>';

        echo '<h3>Ambassadors</h3>';
        foreach ($c['people'] as $i => $p) {
            echo '<div class="njp-person"><b>' . esc_html($p['name']) . '</b>';
            echo '<label>Bio<textarea name="bio[' . $i . ']" rows="5" maxlength="2500" placeholder="When you started playing, favorite Pokemon, why you became an ambassador...">' . esc_textarea($p['bio']) . '</textarea></label>';
            echo $this->image_field('Photo', 'person_photo[' . $i . ']', 'remove_person_photo[' . $i . ']', $p['photo']);
            echo '</div>';
        }
        if (!$c['people']) echo '<p class="njp-mut">No ambassadors listed. Contact the site admin to add names.</p>';
        echo '</form>' . $this->portal_js();

        echo '<details class="njp-card"><summary>Change password</summary><form method="post"><input type="hidden" name="camap_action" value="password">' . $nonce;
        echo '<label>New password<input type="password" name="camap_new1" minlength="8" autocomplete="new-password" required></label>';
        echo '<label>Confirm new password<input type="password" name="camap_new2" minlength="8" autocomplete="new-password" required></label>';
        echo '<button>Change password</button></form></details></div>';
        return ob_get_clean();
    }

    private function image_field($label, $name, $remove, $url) {
        $out = '<div class="njp-img"><span>' . esc_html($label) . '</span>';
        if ($url) $out .= '<img src="' . esc_url($url) . '" alt=""><label class="njp-inline"><input type="checkbox" name="' . esc_attr($remove) . '" value="1"> Remove</label>';
        return $out . '<input type="file" name="' . esc_attr($name) . '" accept="image/jpeg,image/png,image/webp"></div>';
    }

    private function portal_js() {
        return <<<'JS'
<script>
(function(){
var f=document.getElementById('njp-profile');if(!f)return;
var shrink=function(file,max){return new Promise(function(ok){
  if(!/^image\//.test(file.type)||file.size<250000)return ok(file);
  var img=new Image(),u=URL.createObjectURL(file);
  img.onload=function(){var s=Math.min(1,max/Math.max(img.width,img.height)),c=document.createElement('canvas');
    c.width=Math.round(img.width*s);c.height=Math.round(img.height*s);c.getContext('2d').drawImage(img,0,0,c.width,c.height);URL.revokeObjectURL(u);
    var png=file.type==='image/png',t=png?'image/png':'image/jpeg';
    c.toBlob(function(b){ok(b?(b.size<file.size?new File([b],file.name.replace(/\.\w+$/,'')+(png?'.png':'.jpg'),{type:t}):file):file)},t,.9)};
  img.onerror=function(){ok(file)};img.src=u;setTimeout(function(){ok(file)},12000);});};
var busy=false;
f.addEventListener('submit',function(e){
  if(busy)return;e.preventDefault();busy=true;
  var b=f.querySelector('.njp-savebar button');b.disabled=true;b.textContent='Saving\u2026';
  var ins=[].slice.call(f.querySelectorAll('input[type=file]')).filter(function(i){return i.files.length});
  Promise.all(ins.map(function(i){return shrink(i.files[0],i.name==='photo_file'?1440:480).then(function(nf){try{var d=new DataTransfer();d.items.add(nf);i.files=d.files}catch(x){}})}))
    .then(function(){HTMLFormElement.prototype.submit.call(f)});
});
})();
</script>
JS;
    }

    private function portal_css() {
        return '<style>.njp{max-width:760px;margin:0 auto;font-family:Inter,system-ui,sans-serif;color:#eef0f5}.njp h2{margin:0;color:#eef0f5}.njp h3{margin:22px 0 10px;font-size:13px;letter-spacing:.1em;text-transform:uppercase;color:#8b93a7}
.njp-card{background:#161a22;border:1px solid #252b37;border-radius:16px;padding:18px;margin:14px 0}.njp label{display:block;margin:10px 0;font-size:13px;color:#8b93a7}
.njp input:not([type=checkbox]):not([type=file]),.njp textarea{display:block;width:100%;margin-top:4px;padding:10px 12px;border-radius:10px;border:1px solid #252b37;background:#0d0f14;color:#eef0f5;font:inherit;box-sizing:border-box}
.njp button{padding:10px 18px;border:0;border-radius:10px;background:#e63946;color:#fff;font-weight:600;cursor:pointer;margin-top:10px}.njp .njp-ghost{background:#252b37;margin:0}
.njp .njp-savebar{position:sticky;top:76px;z-index:20;display:flex;align-items:center;justify-content:space-between;gap:12px;margin:-4px -4px 8px;padding:10px 12px;border-radius:12px;background:rgba(22,26,34,.92);backdrop-filter:blur(10px);border:1px solid #252b37;color:#8b93a7;font-size:13px}.njp .njp-savebar button{margin:0}
.njp-grid{display:grid;grid-template-columns:1fr 1fr;gap:0 14px}.njp-top{display:flex;justify-content:space-between;align-items:center;gap:10px}.njp-mut{color:#8b93a7;font-size:13px}
.njp-person{border-top:1px solid #252b37;padding-top:12px;margin-top:12px}.njp-img{margin:10px 0;font-size:13px;color:#8b93a7}.njp-img span{display:block;margin-bottom:4px}.njp-img img{display:block;max-width:180px;max-height:140px;border-radius:10px;margin:6px 0;object-fit:cover}
.njp-inline{display:inline!important;margin:0 0 6px!important}.njp-ok,.njp-err{padding:10px 14px;border-radius:10px;margin:10px 0}.njp-ok{background:#123d2a;color:#9ff0c4}.njp-err{background:#4a1418;color:#ffb3b8}
.njp summary{cursor:pointer;font-weight:600}.njp .njp-check{display:flex;flex-wrap:wrap;align-items:center;gap:8px;color:#eef0f5}.njp .njp-check small{flex-basis:100%;color:#8b93a7}@media(max-width:600px){.njp-grid{grid-template-columns:1fr}}</style>';
    }

    /* ---------- admin ---------- */

    public function admin_menu() {
        add_menu_page('CA Map', 'CA Map', 'manage_options', 'ca-map', [$this, 'admin_page'], 'dashicons-groups', 77);
        add_submenu_page('ca-map', 'Communities', 'Communities', 'manage_options', 'ca-map', [$this, 'admin_page']);
        add_submenu_page('ca-map', 'CA Map Settings', 'Settings', 'manage_options', 'ca-map-settings', [$this, 'settings_page']);
    }

    public function settings_page() {
        if (!current_user_can('manage_options')) return;
        $s = $this->settings();
        if (!empty($_POST['camap_settings']) && check_admin_referer('camap_settings')) {
            foreach (['title', 'area', 'regions', 'center', 'bounds', 'portal'] as $k) $s[$k] = sanitize_text_field(wp_unslash($_POST[$k] ?? ''));
            $s['zoom'] = max(2, min(16, (int) ($_POST['zoom'] ?? 9)));
            $s['accent'] = sanitize_hex_color(wp_unslash($_POST['accent'] ?? '')) ?: '#e63946';
            $s['county_lookup'] = empty($_POST['county_lookup']) ? 0 : 1;
            $s['layout'] = empty($_POST['layout']) ? 0 : 1;
            update_option(self::SET, $s, false);
            $this->flush_cache();
            echo '<div class="updated notice"><p>Settings saved.' . ($s['bounds'] !== '' && !$this->bounds() ? ' The map boundary was not understood, so pins are allowed anywhere.' : '') . '</p></div>';
        }
        $f = fn($k, $label, $help, $ph = '') => '<tr><th><label for="cm-' . $k . '">' . $label . '</label></th><td><input id="cm-' . $k . '" name="' . $k . '" value="' . esc_attr($s[$k]) . '" placeholder="' . esc_attr($ph) . '" class="regular-text"><p class="description">' . $help . '</p></td></tr>';
        echo '<div class="wrap"><h1>CA Map Settings</h1><form method="post">';
        wp_nonce_field('camap_settings');
        echo '<input type="hidden" name="camap_settings" value="1"><table class="form-table">';
        echo $f('title', 'Map title', 'Used in link previews (Discord, iMessage).', 'NJ Pokémon GO Communities Map');
        echo $f('area', 'Area name', 'Shown in link previews, e.g. "New Jersey" or "Greater London".', 'New Jersey');
        echo $f('regions', 'Regions', 'Comma separated. Each club picks one and gets that color. Leave empty for no regions.', 'North, Central, South');
        echo $f('center', 'Map center', 'Starting "latitude, longitude". Leave empty to fit all clubs.', '40.25, -74.45');
        echo '<tr><th><label for="cm-zoom">Start zoom</label></th><td><input id="cm-zoom" type="number" min="2" max="16" name="zoom" value="' . esc_attr($s['zoom']) . '"><p class="description">2 = world, 8 = state, 12 = city.</p></td></tr>';
        echo $f('bounds', 'Map boundary', 'Optional "south, west, north, east": a rectangle around your area. A pin outside it is rejected, which catches typos and swapped numbers, and address search prefers results inside it. It is a rectangle, so it can still let in edges of neighboring areas. Leave empty for anywhere.', '38.8, -75.6, 41.4, -73.8');
        echo $f('portal', 'Login page', 'The page that has the [ca_portal] shortcode.', '/ca-profile/');
        echo '<tr><th><label for="cm-accent">Accent color</label></th><td><input id="cm-accent" type="color" name="accent" value="' . esc_attr($s['accent']) . '"></td></tr>';
        echo '<tr><th>County lookup</th><td><label><input type="checkbox" name="county_lookup" value="1"' . checked($s['county_lookup'], 1, false) . '> Fill a club\'s county automatically from its pin (OpenStreetMap)</label></td></tr>';
        echo '<tr><th>Page layout</th><td><label><input type="checkbox" name="layout" value="1"' . checked($s['layout'], 1, false) . '> Use the built-in full-screen layout (slim header with your logo and menu) on the map and login pages</label><p class="description">Turn off to keep your theme\'s normal header, footer and sidebars on those pages.</p></td></tr>';
        echo '</table><p><button class="button button-primary">Save settings</button></p></form></div>';
    }

    public function admin_page() {
        if (!current_user_can('manage_options')) return;
        $all = $this->all();
        if (!empty($_POST['camap_admin']) && check_admin_referer('camap_admin')) {
            $act = sanitize_key($_POST['camap_admin']);
            $slug = sanitize_key($_POST['slug'] ?? '');
            if ($act === 'reset' && isset($all[$slug])) {
                $pw = $this->new_password();
                $all[$slug]['pass_hash'] = wp_hash_password($pw);
                update_option(self::OPT, $all, false);
                echo '<div class="updated notice"><p>' . $this->login_note($slug, $pw) . '</p></div>';
            } elseif ($act === 'delete' && isset($all[$slug])) {
                unset($all[$slug]);
                update_option(self::OPT, $all, false);
                $this->flush_cache();
                echo '<div class="updated notice"><p>Deleted ' . esc_html($slug) . '.</p></div>';
            } elseif ($act === 'people' && isset($all[$slug])) {
                $names = array_filter(array_map('sanitize_text_field', array_map('trim', explode(',', wp_unslash($_POST['names'] ?? '')))));
                $old = [];
                foreach ($all[$slug]['people'] as $p) $old[strtolower($p['name'])] = $p;
                $all[$slug]['people'] = array_values(array_map(fn($n) => $old[strtolower($n)] ?? ['name' => $n, 'bio' => '', 'photo' => ''], $names));
                if (isset($_POST['county'])) $all[$slug]['county'] = preg_replace('/ County$/i', '', sanitize_text_field(wp_unslash($_POST['county'])));
                $note = ' ' . esc_html($this->set_short($all, $slug, wp_unslash($_POST['short'] ?? '')));
                update_option(self::OPT, $all, false);
                $this->flush_cache();
                echo '<div class="updated notice"><p>Saved ' . esc_html($slug) . '.' . $note . '</p></div>';
            } elseif ($act === 'counties') {
                $done = 0; $failed = []; $n = 0;
                if (function_exists('set_time_limit')) @set_time_limit(300);
                foreach ($all as $s => &$row) {
                    if (!empty($row['county'])) continue;
                    if (empty($row['lat']) || empty($row['lng'])) { $failed[] = $s; continue; }
                    if ($n++) sleep(1);
                    $name = $this->county($row['lat'], $row['lng']);
                    if ($name) { $row['county'] = $name; $done++; } else { $failed[] = $s; }
                }
                unset($row);
                update_option(self::OPT, $all, false);
                $this->flush_cache();
                echo '<div class="updated notice"><p>' . ($done ? 'Counties filled for ' . $done . ' groups.' : 'No counties needed filling.') . ($failed ? ' Failed: ' . esc_html(implode(', ', $failed)) : '') . '</p></div>';
            } elseif ($act === 'events') {
                $old = get_option(self::EV_OPT, ['t' => 0, 'list' => []]);
                $list = $this->fetch_events($old['list']);
                update_option(self::EV_OPT, ['t' => time(), 'list' => $list], false);
                $this->flush_cache();
                echo '<div class="updated notice"><p>Meetups refreshed: ' . count(array_filter($list, fn($e) => $e['end'] > time())) . ' upcoming.</p></div>';
            } elseif ($act === 'add') {
                $r = $this->add_club(wp_unslash($_POST), $all, true);
                if (is_string($r)) {
                    echo '<div class="error notice"><p>' . esc_html($r) . '</p></div>';
                } else {
                    update_option(self::OPT, $all, false);
                    $this->flush_cache();
                    echo '<div class="updated notice"><p>Added ' . esc_html($all[$r[0]]['club']) . '. ' . $this->login_note($r[0], $r[1]) . '</p>' . $this->cmpf_note() . '</div>';
                }
            } elseif ($act === 'csv') {
                $this->import_csv($all);
            }
        }
        $regions = $this->regions();
        echo '<div class="wrap"><h1>CA Map: Communities</h1><p>Put <code>[ca_map]</code> on your map page and <code>[ca_portal]</code> on your ambassador login page. Map title, regions and area live under <a href="' . esc_url(admin_url('admin.php?page=ca-map-settings')) . '">Settings</a>.</p>';
        echo '<details style="margin:12px 0"><summary class="button button-primary">+ Add community</summary><form method="post" style="display:grid;grid-template-columns:repeat(4,1fr);gap:8px;margin-top:10px;max-width:1000px">';
        wp_nonce_field('camap_admin');
        echo '<input type="hidden" name="camap_admin" value="add"><input name="club" placeholder="Club name *" required><input name="town" placeholder="Town *" required><input name="slug" placeholder="Username (default: town)">' . ($regions ? '<select name="region">' . implode('', array_map(fn($r) => '<option>' . esc_html($r) . '</option>', $regions)) . '</select>' : '<input type="hidden" name="region" value=""><span></span>');
        echo '<input name="coords" placeholder="Map pin: latitude, longitude *" required><input name="names" placeholder="Ambassadors (comma separated)"><input name="campfire" placeholder="Campfire club share link" style="grid-column:span 2"><button class="button button-primary" style="grid-column:span 4;justify-self:start">Add community</button></form></details>';
        echo '<details style="margin:12px 0"><summary class="button">Import clubs from CSV</summary><form method="post" enctype="multipart/form-data" style="margin-top:10px;max-width:1000px">';
        wp_nonce_field('camap_admin');
        echo '<input type="hidden" name="camap_admin" value="csv"><p>Start from the <a href="' . esc_url(plugins_url('clubs-template.csv', __FILE__)) . '">CSV template</a>. In Google Sheets use <b>File, Download, Comma-separated values</b>. Required columns: <code>club</code>, <code>town</code>, and either <code>coords</code> or <code>lat</code> + <code>lng</code>. Optional: <code>username</code>, <code>region</code>, <code>county</code>, <code>ambassadors</code> (comma separated), <code>campfire_link</code>, <code>meetup_spot</code>, <code>description</code>, <code>instagram</code>, <code>facebook</code>, <code>discord</code>, <code>tiktok</code>, <code>youtube</code>, <code>linktree</code>, <code>website</code>.</p><p>Safe to re-upload an updated sheet: clubs whose name is already on the map are skipped, so only new clubs are added and nothing that ambassadors edited is changed.</p><input type="file" name="csv" accept=".csv,text/csv" required> <button class="button button-primary">Import</button></form></details>';
        echo '<table class="widefat striped"><thead><tr><th>Username</th><th>Club</th><th>County</th><th>Ambassadors (comma separated) / short link</th><th>Last update</th><th></th></tr></thead><tbody>';
        foreach ($all as $slug => $c) {
            $names = esc_attr(implode(', ', wp_list_pluck($c['people'], 'name')));
            echo '<tr><td><code>' . esc_html($slug) . '</code></td><td>' . esc_html($c['club']) . '</td><td><input form="njc-' . esc_attr($slug) . '" name="county" value="' . esc_attr($c['county'] ?? '') . '" placeholder="missing" style="width:110px' . (empty($c['county']) ? ';border-color:#b32d2e' : '') . '"></td><td><form method="post" id="njc-' . esc_attr($slug) . '" style="display:flex;gap:6px">';
            wp_nonce_field('camap_admin');
            echo '<input type="hidden" name="camap_admin" value="people"><input type="hidden" name="slug" value="' . esc_attr($slug) . '"><input name="names" value="' . $names . '" style="width:100%"><span style="white-space:nowrap;align-self:center">/</span><input name="short" value="' . esc_attr($this->shorts()[$slug]) . '" title="Short link: ' . esc_attr(home_url('/')) . '..." style="width:110px"><button class="button">Save</button></form></td>';
            echo '<td>' . ($c['updated'] ? esc_html(wp_date('M j, Y g:i A', $c['updated'])) : '&mdash;') . '</td><td><form method="post">';
            wp_nonce_field('camap_admin');
            echo '<input type="hidden" name="camap_admin" value="reset"><input type="hidden" name="slug" value="' . esc_attr($slug) . '"><button class="button" onclick="return confirm(\'Make a new password? The old one stops working.\')">New password</button></form><form method="post" style="margin-top:4px">';
            wp_nonce_field('camap_admin');
            echo '<input type="hidden" name="camap_admin" value="delete"><input type="hidden" name="slug" value="' . esc_attr($slug) . '"><button class="button-link-delete" style="border:0;background:none;cursor:pointer" onclick="return confirm(\'Delete ' . esc_attr($c['club']) . ' from the map? This cannot be undone.\')">Delete</button></form></td></tr>';
        }
        $ev = get_option(self::EV_OPT, ['t' => 0]);
        echo '</tbody></table><form method="post" style="margin-top:20px">';
        wp_nonce_field('camap_admin');
        echo '<input type="hidden" name="camap_admin" value="events"><button class="button button-primary">Refresh meetups now</button> <span class="description">Last pulled from cmpf-tools: ' . ($ev['t'] ? esc_html(wp_date('M j, g:i A', $ev['t'])) : 'never') . '. Clubs must be added on <a href="https://cmpf-tools.de/tracker/club/import" target="_blank" rel="noopener">cmpf-tools.de/tracker/club/import</a> before their meetups appear.</span></form><form method="post" style="margin-top:10px">';
        wp_nonce_field('camap_admin');
        echo '<input type="hidden" name="camap_admin" value="counties"><button class="button">Fill missing counties from map pins</button></form></div>';
    }

    /* Adds one club to $all from form/CSV fields. Returns [slug, password] or an error string. */
    private function add_club($r, &$all, $lookup) {
        $r = array_map(fn($v) => is_string($v) ? trim($v) : $v, (array) $r);
        $town = sanitize_text_field($r['town'] ?? '');
        $club = sanitize_text_field($r['club'] ?? '');
        $slug = sanitize_key(($r['slug'] ?? '') ?: ($r['username'] ?? '') ?: str_replace(' ', '', $town));
        $coords = ($r['coords'] ?? '') ?: (($r['lat'] ?? '') !== '' ? $r['lat'] . ', ' . ($r['lng'] ?? '') : '');
        $ll = $this->parse_ll($coords);
        if (!$town || !$club || !$slug) return 'Club name and town are required.';
        if (!$ll) return 'Map pin "' . $coords . '" is not a "latitude, longitude" inside the map boundary.';
        if (isset($all[$slug])) return 'Username ' . $slug . ' is already taken.';
        [$lat, $lng] = $ll;
        $pw = $this->new_password();
        $names = array_filter(array_map('sanitize_text_field', array_map('trim', explode(',', (string) (($r['names'] ?? '') ?: ($r['ambassadors'] ?? ''))))));
        $county = preg_replace('/ County$/i', '', sanitize_text_field($r['county'] ?? ''));
        $c = [
            'club' => $club, 'town' => $town, 'region' => sanitize_text_field($r['region'] ?? ''),
            'campfire_link' => '', 'cmpf_tracker_url' => '',
            'meetup_spot' => mb_substr(sanitize_text_field($r['meetup_spot'] ?? ''), 0, 120),
            'description' => mb_substr(sanitize_textarea_field($r['description'] ?? ''), 0, 600),
            'logo_url' => '', 'photo_url' => '',
            'lat' => $lat, 'lng' => $lng,
            'county' => $county ?: ($lookup ? $this->county($lat, $lng) : ''),
            'people' => array_values(array_map(fn($n) => ['name' => $n, 'bio' => '', 'photo' => ''], $names)),
            'pass_hash' => wp_hash_password($pw), 'updated' => 0,
        ];
        foreach (['instagram', 'facebook', 'discord', 'tiktok', 'youtube', 'linktree', 'other_link'] as $k) {
            $c[$k] = $this->norm_url($k, (string) ($r[$k] ?? ($k === 'other_link' ? ($r['website'] ?? '') : '')));
        }
        $cf = $this->campfire_id((string) (($r['campfire'] ?? '') ?: ($r['campfire_link'] ?? '')));
        if ($cf) {
            $c['campfire_link'] = 'https://campfire.onelink.me/eBr8?af_dp=campfire://&af_force_deeplink=true&deep_link_sub1=' . base64_encode('r=clubs&c=' . $cf . '&i=true');
            $c['cmpf_tracker_url'] = 'https://cmpf-tools.de/tracker/club/' . $cf;
            update_option(self::EV_OPT, ['t' => 0, 'list' => []], false);
        }
        $all[$slug] = $c;
        return [$slug, $pw];
    }

    /* Adds new clubs from an uploaded CSV. Rows whose club name or username already exists are skipped. */
    private function import_csv(&$all) {
        $f = $_FILES['csv']['tmp_name'] ?? '';
        $h = $f && is_uploaded_file($f) ? fopen($f, 'r') : false;
        if (!$h) { echo '<div class="error notice"><p>Choose a CSV file first.</p></div>'; return; }
        $head = fgetcsv($h);
        $head = array_map(fn($k) => str_replace([' ', '-'], '_', strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $k)))), (array) $head);
        if (!in_array('club', $head, true) || !in_array('town', $head, true)) { fclose($h); echo '<div class="error notice"><p>The first row must be column names, including at least <code>club</code> and <code>town</code>. Start from the template.</p></div>'; return; }
        $names = array_flip(array_map(fn($c) => strtolower(trim($c['club'])), $all));
        $added = []; $skipped = []; $failed = []; $line = 1;
        while (($row = fgetcsv($h)) !== false) {
            $line++;
            if (!array_filter($row, fn($v) => trim((string) $v) !== '')) continue;
            $r = array_combine($head, array_pad(array_slice($row, 0, count($head)), count($head), ''));
            $name = strtolower(trim($r['club'] ?? ''));
            $user = sanitize_key(($r['username'] ?? '') ?: str_replace(' ', '', $r['town'] ?? ''));
            if (isset($names[$name]) || ($user !== '' && isset($all[$user]) && strtolower(trim($all[$user]['club'])) === $name)) { $skipped[] = $r['club']; continue; }
            $res = $this->add_club($r, $all, false);
            if (is_string($res)) { $failed[] = 'Row ' . $line . ' (' . ($r['club'] ?? '?') . '): ' . $res; continue; }
            $names[$name] = 1;
            $added[] = [$all[$res[0]]['club'], $res[0], $res[1]];
        }
        fclose($h);
        if ($added) { update_option(self::OPT, $all, false); $this->flush_cache(); }
        echo '<div class="updated notice"><p><b>CSV import:</b> ' . count($added) . ' added, ' . count($skipped) . ' already on the map (skipped), ' . count($failed) . ' with problems.</p>';
        if ($failed) echo '<ul style="list-style:disc;margin-left:20px">' . implode('', array_map(fn($x) => '<li>' . esc_html($x) . '</li>', $failed)) . '</ul>';
        if ($added) {
            $url = home_url($this->settings()['portal']);
            $csv = "club,username,password,login_page\n" . implode("\n", array_map(fn($a) => '"' . str_replace('"', '""', $a[0]) . '",' . $a[1] . ',' . $a[2] . ',' . $url, $added));
            echo '<p>New logins. <b>Copy these now, the passwords are only shown once.</b> Paste into a spreadsheet to send them out.</p><textarea readonly rows="' . min(15, count($added) + 2) . '" style="width:100%;font-family:monospace" onclick="this.select()">' . esc_textarea($csv) . '</textarea>';
            echo '<p>Next: fill in missing counties with the button below, then add each new club on <a href="https://cmpf-tools.de/tracker/club/import" target="_blank" rel="noopener">cmpf-tools.de</a> so their meetups show up.</p>';
        }
        echo '</div>';
    }

    private function cmpf_note() {
        return '<p><b>For meetups to show:</b> paste the club\'s Campfire link on <a href="https://cmpf-tools.de/tracker/club/import" target="_blank" rel="noopener">cmpf-tools.de/tracker/club/import</a>. Without this step, the club\'s Campfire meetups won\'t appear on the map.</p>';
    }

    private function login_note($slug, $pw) {
        $url = home_url($this->settings()['portal']);
        return 'Send this to the club, it is only shown once: login page <a href="' . esc_url($url) . '" target="_blank">' . esc_html($url) . '</a>, username <code>' . esc_html($slug) . '</code>, password <code>' . esc_html($pw) . '</code>. They can change the password after logging in.';
    }

    private function county($lat, $lng) {
        if (!$this->settings()['county_lookup']) return '';
        $r = wp_remote_get(add_query_arg(['lat' => $lat, 'lon' => $lng, 'format' => 'json', 'zoom' => 8], 'https://nominatim.openstreetmap.org/reverse'), ['timeout' => 6, 'user-agent' => 'CA-Map WordPress plugin (' . home_url('/') . ')']);
        if (is_wp_error($r)) return '';
        $a = json_decode(wp_remote_retrieve_body($r), true)['address'] ?? [];
        $name = $a['county'] ?? $a['state_district'] ?? $a['city'] ?? '';
        return $name ? preg_replace('/ County$/i', '', sanitize_text_field($name)) : '';
    }

    private function flush_cache() {
        if (function_exists('wp_cache_flush')) wp_cache_flush();
        if (function_exists('rocket_clean_domain')) rocket_clean_domain();
        if (function_exists('w3tc_flush_all')) w3tc_flush_all();
        if (function_exists('wp_cache_clear_cache')) wp_cache_clear_cache();
        if (class_exists('LiteSpeed_Cache_API')) LiteSpeed_Cache_API::purge_all();
        if (function_exists('sg_cachepress_purge_cache')) sg_cachepress_purge_cache();
        do_action('camap_cache_flush');
    }
}

new CA_Map();
