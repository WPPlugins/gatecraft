<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<?php include_template('admin/partials/event_head', ['ev' => $ev, 'tab' => 'discounts']); ?>
<?php include_template('admin/partials/discounts', get_defined_vars()); ?>
