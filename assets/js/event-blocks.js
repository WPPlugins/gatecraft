/* The "Gatecraft event" and "Gatecraft ticket button" blocks in the block editor: pick the event from a list,
   no shortcode to type. Both are drawn on the server ([gatecraft_event] and [gatecraft_button]), so the editor shows
   what visitors see. Plain script, no build step: it uses the editor's own React (wp.element). */
(function (wp) {
  'use strict';
  if (!wp || !wp.blocks || !wp.element) return;
  var el = wp.element.createElement;
  var be = wp.blockEditor || wp.editor;
  var C = wp.components;
  var cfg = window.gcEventBlocks || { events: {} };
  var events = [{ value: '', label: 'Choose an event' }].concat(Object.keys(cfg.events).map(function (k) { return { value: k, label: cfg.events[k] }; }));
  var picker = function (a, set, key) {
    return el(C.SelectControl, { label: 'Event', value: a[key], options: events, onChange: function (v) { var o = {}; o[key] = v; set(o); } });
  };

  wp.blocks.registerBlockType('gatecraft/event', {
    apiVersion: 3,
    title: 'Gatecraft event',
    description: 'A whole Gatecraft event page with its ticket form, inside this page.',
    category: 'widgets',
    icon: 'tickets-alt',
    keywords: ['event', 'tickets', 'booking'],
    attributes: { slug: { type: 'string', default: '' } },
    supports: { html: false },
    edit: function (props) {
      var a = props.attributes, set = props.setAttributes;
      return el('div', be.useBlockProps ? be.useBlockProps() : {},
        el(be.InspectorControls, {}, el(C.PanelBody, { title: 'Event' }, picker(a, set, 'slug'))),
        a.slug ? el(wp.serverSideRender, { block: 'gatecraft/event', attributes: a }) : el(C.Placeholder, { icon: 'tickets-alt', label: 'Gatecraft event' }, picker(a, set, 'slug'))
      );
    },
    save: function () { return null; }
  });

  wp.blocks.registerBlockType('gatecraft/button', {
    apiVersion: 3,
    title: 'Gatecraft ticket button',
    description: 'A button that opens the ticket page of one event.',
    category: 'widgets',
    icon: 'button',
    keywords: ['tickets', 'button', 'buy'],
    attributes: { event: { type: 'string', default: '' }, label: { type: 'string', default: 'Get tickets' } },
    supports: { html: false },
    edit: function (props) {
      var a = props.attributes, set = props.setAttributes;
      return el('div', be.useBlockProps ? be.useBlockProps() : {},
        el(be.InspectorControls, {}, el(C.PanelBody, { title: 'Button' },
          picker(a, set, 'event'),
          el(C.TextControl, { label: 'Button text', value: a.label, maxLength: 60, onChange: function (v) { set({ label: v }); } })
        )),
        a.event ? el(wp.serverSideRender, { block: 'gatecraft/button', attributes: a }) : el(C.Placeholder, { icon: 'button', label: 'Gatecraft ticket button' }, picker(a, set, 'event'))
      );
    },
    save: function () { return null; }
  });
})(window.wp);
