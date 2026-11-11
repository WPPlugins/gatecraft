<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<div class="page-head"><div><a class="back" href="/admin/events"><?php echo wp_kses( icon('arrow-left'), allowed_html() ); ?> Events</a><h1 class="mt-8">Import an event</h1>
  <p class="small muted mt-8">Bring in an event file made by Gatecraft or the standalone version.</p></div></div>
<section class="card main stack">
  <form method="post" action="/admin/events/import" enctype="multipart/form-data" class="stack">
    <?php echo wp_kses( csrf_field(), allowed_html() ); ?>
    <div class="field"><label for="pack">Event file</label><input id="pack" type="file" name="pack" accept=".json,application/json" required><span class="help">A file ending in .gcevent.json.</span></div>
    <div class="field"><label for="imp_pw">Password (only if the file is encrypted)</label><input id="imp_pw" type="password" name="password" autocomplete="off"></div>
    <?php if ($canBookings): ?>
    <label class="field-check"><input type="checkbox" name="with_bookings" value="1"><span>Also import the bookings, if the file has them<small class="help">Tickets keep their codes, so printed and emailed QR codes still scan. Bookings whose reference or ticket code already exists here are skipped.</small></span></label>
    <?php endif; ?>
    <p class="small muted">The event is created as a draft. Venues and discount codes that already exist here are reused, and the page address gets a number if it is taken. Anything this system cannot hold is listed after the import.</p>
    <div class="form-actions"><a class="btn btn-cancel" href="/admin/events">Cancel</a><button class="btn btn-save" type="submit">Import event</button></div>
  </form>
</section>
