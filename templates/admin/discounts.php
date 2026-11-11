<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<div class="page-head"><div><h1>Discounts</h1><p>Codes and automatic discounts across all events. Category-specific discounts are created from each event's Discounts tab.</p></div></div>
<?php include_template('admin/partials/discounts', get_defined_vars()); ?>
