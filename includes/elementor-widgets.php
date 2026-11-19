<?php
/**
 * The Elementor widget classes. Loaded only from Elementor's "elementor/widgets/register" hook (includes/elementor.php),
 * so \Elementor\Widget_Base always exists here. Rendering goes through the shortcode functions in includes/wp.php.
 */

namespace Gatecraft;

defined('ABSPATH') || exit;

abstract class Elementor_Widget extends \Elementor\Widget_Base
{
    public function get_categories(): array
    {
        return ['gatecraft'];
    }

    public function get_keywords(): array
    {
        return ['gatecraft', 'tickets', 'event', 'booking'];
    }

    /** Bookings and ticket counts change all the time: never let Elementor cache the output. */
    protected function is_dynamic_content(): bool
    {
        return true;
    }

    /** A short note shown only to editors, for a widget that has nothing to show yet. */
    protected function editor_note(string $msg): void
    {
        if (elementor_editing()) echo '<div class="gatecraft-elementor-note" style="padding:16px;border:1px dashed #c5c5c5;border-radius:8px;font:14px/1.5 sans-serif;color:#555">' . esc_html($msg) . '</div>';
    }

    /** Prints a shortcode's output. It is built from Gatecraft's templates and already escaped there, as for the shortcode. */
    protected function print_block(string $html): void
    {
        echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- output of gatecraft_shortcode_*(), escaped and filtered with wp_kses() where it is built
    }

    /** The event picker shared by the event and button widgets. */
    protected function event_control(): void
    {
        $events = elementor_event_options();
        if (!$events) {
            $this->add_control('no_events', ['type' => \Elementor\Controls_Manager::RAW_HTML, 'raw' => esc_html(t('Publish an event in Gatecraft first. It will then appear here.'))]);
        }
        $this->add_control('event', [
            'label' => t('Event'),
            'type' => \Elementor\Controls_Manager::SELECT,
            'options' => ['' => t('Choose an event')] + $events,
            'default' => (string)(array_key_first($events) ?? ''),
        ]);
    }
}

class Elementor_Event_Widget extends Elementor_Widget
{
    public function get_name(): string { return 'gatecraft_event'; }
    public function get_title(): string { return t('Gatecraft event'); }
    public function get_icon(): string { return 'eicon-single-post'; }

    protected function register_controls(): void
    {
        $this->start_controls_section('content', ['label' => t('Event')]);
        $this->event_control();
        $this->add_control('help', ['type' => \Elementor\Controls_Manager::RAW_HTML, 'raw' => esc_html(t('Shows the whole event page with booking: details, tickets and checkout.')), 'content_classes' => 'elementor-descriptor']);
        $this->end_controls_section();
    }

    protected function render(): void
    {
        $slug = (string)$this->get_settings_for_display('event');
        if ($slug === '') { $this->editor_note(t('Choose an event for this Gatecraft block.')); return; }
        $html = gatecraft_shortcode_event(['slug' => $slug]);
        if ($html === '') { $this->editor_note(t('This event is no longer published.')); return; }
        $this->print_block($html);
    }
}

class Elementor_Events_Widget extends Elementor_Widget
{
    public function get_name(): string { return 'gatecraft_events'; }
    public function get_title(): string { return t('Gatecraft events'); }
    public function get_icon(): string { return 'eicon-posts-grid'; }

    protected function register_controls(): void
    {
        $this->start_controls_section('content', ['label' => t('Events')]);
        $this->add_control('limit', ['label' => t('Number of events'), 'type' => \Elementor\Controls_Manager::NUMBER, 'min' => 1, 'max' => 60, 'default' => 6]);
        $this->add_control('category', ['label' => t('Category'), 'type' => \Elementor\Controls_Manager::SELECT, 'options' => elementor_category_options(), 'default' => '']);
        $this->add_control('view', ['label' => t('Layout'), 'type' => \Elementor\Controls_Manager::SELECT, 'default' => '', 'options' => [
            '' => t('Default (as in Gatecraft settings)'), 'small' => t('Small cards'), 'medium' => t('Medium cards'), 'wide' => t('Wide cards'), 'full' => t('Full width cards'), 'list' => t('List'), 'calendar' => t('Month calendar'),
        ]]);
        $this->end_controls_section();
    }

    protected function render(): void
    {
        $s = $this->get_settings_for_display();
        $html = gatecraft_shortcode_events(['limit' => max(1, min(60, (int)($s['limit'] ?? 6))), 'category' => (string)($s['category'] ?? ''), 'view' => (string)($s['view'] ?? '')]);
        if (!str_contains($html, 'href=')) { $this->editor_note(t('No upcoming public events to show yet.')); }
        $this->print_block($html);
    }
}

class Elementor_Button_Widget extends Elementor_Widget
{
    public function get_name(): string { return 'gatecraft_button'; }
    public function get_title(): string { return t('Gatecraft ticket button'); }
    public function get_icon(): string { return 'eicon-button'; }

    protected function register_controls(): void
    {
        $this->start_controls_section('content', ['label' => t('Button')]);
        $this->event_control();
        $this->add_control('label', ['label' => t('Button text'), 'type' => \Elementor\Controls_Manager::TEXT, 'default' => t('Get tickets')]);
        $this->add_responsive_control('align', [
            'label' => t('Alignment'),
            'type' => \Elementor\Controls_Manager::CHOOSE,
            'options' => ['left' => ['title' => t('Left'), 'icon' => 'eicon-text-align-left'], 'center' => ['title' => t('Center'), 'icon' => 'eicon-text-align-center'], 'right' => ['title' => t('Right'), 'icon' => 'eicon-text-align-right']],
            'selectors' => ['{{WRAPPER}} .elementor-widget-container, {{WRAPPER}}' => 'text-align: {{VALUE}};'],
        ]);
        $this->end_controls_section();
    }

    protected function render(): void
    {
        $s = $this->get_settings_for_display();
        $slug = (string)($s['event'] ?? '');
        if ($slug === '') { $this->editor_note(t('Choose an event for this ticket button.')); return; }
        $label = trim((string)($s['label'] ?? '')) ?: t('Get tickets');
        $this->print_block(gatecraft_shortcode_button(['event' => $slug, 'label' => $label]));
    }
}
