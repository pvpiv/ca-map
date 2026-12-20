<?php
/* Full-screen page layout for the [ca_map] and [ca_portal] pages. Works with block and classic themes. */
if (!defined('ABSPATH')) exit;
$accent = sanitize_hex_color(get_option('camap_settings', [])['accent'] ?? '') ?: '#e63946';
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo('charset'); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<script>try{document.documentElement.dataset.njtheme=localStorage.getItem('camap-theme')||'dark'}catch(e){}</script>
<?php wp_head(); ?>
<style>
body{margin:0;background:#0d0f14!important;color:#eef0f5}
html,body{overflow-x:clip}
.camap-shell{--acc:<?php echo esc_html($accent); ?>;--mut:#8b93a7;--line:#252b37;font-family:Inter,system-ui,sans-serif;color:#eef0f5;background:#0d0f14;min-height:100vh}
.camap-shell a{color:inherit}
.camap-header{position:sticky;top:0;z-index:50;display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;padding:12px clamp(16px,4vw,48px);background:rgba(13,15,20,.82);backdrop-filter:blur(12px);border-bottom:1px solid var(--line)}
.camap-brand{display:flex;align-items:center;gap:12px;text-decoration:none}
.camap-brand img{width:40px!important;height:40px!important;border-radius:10px;object-fit:cover}
.camap-brand b{font-size:18px;font-weight:700;letter-spacing:-.01em;color:#eef0f5}
.camap-nav,.camap-nav ul{display:flex;align-items:center;gap:18px;margin:0;padding:0;list-style:none;font-size:14px;color:#c9cdd8}
.camap-nav a{text-decoration:none}.camap-nav a:hover{color:#fff}
.camap-nav ul ul{display:none}
.camap-main{padding:0 clamp(12px,4vw,48px) 60px}
.camap-main>*{max-width:1280px;margin-left:auto;margin-right:auto}
body:has(#camap) .camap-main{padding:0}
body:has(#camap) .camap-main>*{max-width:none}
html[data-njtheme=light] body,html[data-njtheme=light] .camap-shell{background:#f6f7fb!important;color:#14171f}
html[data-njtheme=light] .camap-shell{--line:#e2e5ec;--mut:#6b7280}
html[data-njtheme=light] .camap-header{background:rgba(246,247,251,.85)}
html[data-njtheme=light] .camap-brand b{color:#14171f}
html[data-njtheme=light] .camap-nav,html[data-njtheme=light] .camap-nav ul{color:#3d4452}
html[data-njtheme=light] .camap-nav a:hover{color:#000}
@media(max-width:700px){.camap-header{padding:8px 12px;gap:10px}.camap-brand b{font-size:15px}.camap-nav,.camap-nav ul{gap:10px}}
</style>
</head>
<body <?php body_class('camap-page'); ?>>
<?php wp_body_open(); ?>
<div class="camap-shell">
<header class="camap-header">
<a class="camap-brand" href="<?php echo esc_url(home_url('/')); ?>">
<?php
$logo = get_theme_mod('custom_logo') ? wp_get_attachment_image_url(get_theme_mod('custom_logo'), 'thumbnail') : get_site_icon_url(80);
if ($logo) echo '<img src="' . esc_url($logo) . '" alt="">';
?>
<b><?php bloginfo('name'); ?></b></a>
<nav class="camap-nav">
<?php
if (has_nav_menu('primary')) wp_nav_menu(['theme_location' => 'primary', 'container' => false, 'depth' => 1, 'fallback_cb' => false]);
elseif (function_exists('wp_is_block_theme') && wp_is_block_theme()) echo do_blocks('<!-- wp:navigation {"overlayMenu":"mobile","layout":{"type":"flex","justifyContent":"right"}} /-->');
?>
</nav>
</header>
<main class="camap-main">
<?php while (have_posts()) { the_post(); the_content(); } ?>
</main>
</div>
<?php wp_footer(); ?>
</body>
</html>
