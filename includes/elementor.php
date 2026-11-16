<?php
/**
 * Elementor widgets: "Gatecraft event", "Gatecraft events" and "Gatecraft ticket button", in their own Gatecraft group
 * in Elementor's panel. Each widget prints exactly what its shortcode prints, so a page behaves the same whichever way
 * the block was added. Nothing here runs unless Elementor is active: the widget classes are only loaded from
 * Elementor's own registration hook (includes/elementor-widgets.php).
 */

namespace Gatecraft;

defined('ABSPATH') || exit;

add_action('elementor/elements/categories_registered', function ($manager) {
    $manager->add_category('gatecraft', ['title' => 'Gatecraft', 'icon' => 'eicon-ticket']);
});

add_action('elementor/widgets/register', function ($widgets) {
    require_once GATECRAFT_DIR . 'includes/elementor-widgets.php';
    $widgets->register(new Elementor_Event_Widget());
    $widgets->register(new Elementor_Events_Widget());
    $widgets->register(new Elementor_Button_Widget());
});

/** Events a widget can show: published, public or unlisted, upcoming first. Address => "Title, date". */
function elementor_event_options(): array
{
    $out = [];
    // Unlisted events are link-only: their address is the secret. Only people who manage Gatecraft events see them
    // in the list; other page editors (for example Authors or Contributors) see public events only.
    $only_public = current_user_can_perm('events') ? '' : " AND visibility = 'public'";
    $rows = q("SELECT slug, title, starts_at, visibility FROM {events} WHERE status = 'published'" . $only_public . " ORDER BY starts_at < ?, starts_at LIMIT 300", [now()])->fetchAll();
    foreach ($rows as $r) {
        $label = (string)$r['title'] . ', ' . ldate('j M Y', lstrtotime((string)$r['starts_at']));
        if ($r['visibility'] === 'unlisted') $label .= ' (' . t('unlisted') . ')';
        $out[(string)$r['slug']] = $label;
    }
    return $out;
}

/** Event categories in use, for the events grid filter. */
function elementor_category_options(): array
{
    $out = ['' => t('All categories')];
    foreach (q("SELECT DISTINCT category FROM {events} WHERE category <> '' ORDER BY category")->fetchAll() as $r) $out[(string)$r['category']] = (string)$r['category'];
    return $out;
}

/** True when this request is Elementor's editor or its preview, where an empty widget should explain itself. */
function elementor_editing(): bool
{
    return class_exists('\Elementor\Plugin') && \Elementor\Plugin::$instance->editor && (\Elementor\Plugin::$instance->editor->is_edit_mode() || \Elementor\Plugin::$instance->preview->is_preview_mode());
}
