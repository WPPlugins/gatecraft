/* The "Gatecraft events" block in the block editor: a list, cards or a month calendar of upcoming public events.
   The block is drawn on the server (gatecraft_shortcode_events()), so the editor shows the same thing visitors see.
   Plain script, no build step: it uses the editor's own React (wp.element). */
(function (wp) {
  'use strict';
  if (!wp || !wp.blocks || !wp.element) return;
  var el = wp.element.createElement;
  var be = wp.blockEditor || wp.editor;
  var C = wp.components;
  var cfg = window.gcEventsBlock || { views: {}, categories: [] };
  var opts = function (o) { return Object.keys(o).map(function (k) { return { value: k, label: o[k] }; }); };
  wp.blocks.registerBlockType('gatecraft/events', {
    apiVersion: 3,
    title: 'Gatecraft events',
    description: 'Upcoming public events from Gatecraft: cards, a list or a month calendar.',
    category: 'widgets',
    icon: 'calendar-alt',
    keywords: ['events', 'tickets', 'calendar'],
    attributes: { view: { type: 'string', default: '' }, limit: { type: 'number', default: 6 }, category: { type: 'string', default: '' } },
    supports: { html: false },
    edit: function (props) {
      var a = props.attributes, set = props.setAttributes;
      return el('div', be.useBlockProps ? be.useBlockProps() : {},
        el(be.InspectorControls, {},
          el(C.PanelBody, { title: 'Events' },
            el(C.SelectControl, { label: 'Layout', value: a.view, options: [{ value: '', label: 'Default (as in Gatecraft settings)' }].concat(opts(cfg.views)), onChange: function (v) { set({ view: v }); } }),
            a.view === 'calendar' ? null : el(C.RangeControl, { label: 'Number of events', value: a.limit, min: 1, max: 60, onChange: function (v) { set({ limit: v || 6 }); } }),
            el(C.SelectControl, { label: 'Category', value: a.category, options: [{ value: '', label: 'All categories' }].concat(cfg.categories.map(function (c) { return { value: c, label: c }; })), onChange: function (v) { set({ category: v }); } })
          )
        ),
        el(wp.serverSideRender, { block: 'gatecraft/events', attributes: a })
      );
    },
    save: function () { return null; }
  });
})(window.wp);
