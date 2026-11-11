<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<div class="om-row card-inset" data-row>
  <input type="hidden" name="om[<?php echo esc_attr( $k ); ?>][id]" value="<?php echo esc_attr( $m['id'] ); ?>">
  <div class="form-grid">
    <?php echo wp_kses( field('text', "om[$k][name]", 'Method name', $m['name'], ['maxlength' => 60, 'placeholder' => 'PayPay', 'id' => 'om_' . $k . '_n']), allowed_html() ); ?>
    <div class="row om-actions">
      <label class="field-check"><input type="checkbox" name="om[<?php echo esc_attr( $k ); ?>][on]" value="1"<?php echo esc_html( $m['on'] ? ' checked' : '' ); ?>><span>On</span></label>
      <button class="btn btn-sm" type="button" data-remove-row>Remove</button>
    </div>
    <?php echo wp_kses( field('textarea', "om[$k][instructions]", 'Instructions shown to the buyer', $m['instructions'], ['rows' => 3, 'maxlength' => 2000, 'class' => 'span-all', 'id' => 'om_' . $k . '_i', 'placeholder' => 'Send {amount} with PayPay to ID: ... Write {booking_reference} in the message.']), allowed_html() ); ?>
  </div>
</div>
