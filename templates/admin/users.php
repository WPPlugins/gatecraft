<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<?php $roles = ['manager' => 'Manager', 'checkin' => 'Check-in staff', 'customer' => 'No ticketing access']; ?>
<div class="page-head"><div><h1>Staff and roles</h1><p>Ticketing access for WordPress users. WordPress administrators always have full access and are managed on the <a href="<?php echo esc_url( admin_url('users.php') ); ?>">Users screen</a>.</p></div></div>
<form class="card filters" method="post" action="/admin/users/invite">
  <?php echo wp_kses( csrf_field(), allowed_html() ); ?>
  <?php echo wp_kses( field('email', 'email', 'Add staff by email', '', ['required' => true, 'placeholder' => 'name@company.com', 'help' => 'Uses their existing WordPress account, or creates one and emails them a link to set a password.']), allowed_html() ); ?>
  <?php echo wp_kses( field('select', 'role', 'Role', 'checkin', ['options' => ['checkin' => 'Check-in staff', 'manager' => 'Manager']]), allowed_html() ); ?>
  <button class="btn btn-save" type="submit">Send invite</button>
</form>
<section class="card card-flush">
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Person</th><th>Access</th><th>2-step</th><th>Last ticketing sign-in</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): $gc_self = (int)$r['id'] === (int)$me['id']; ?>
      <tr>
        <td><strong><?php echo esc_html( $r['name'] ?: $r['login'] ); ?></strong><?php echo $gc_self ? ' <span class="badge badge-grey">You</span>' : ''; ?><div class="tiny muted"><?php echo esc_html( $r['email'] ); ?></div></td>
        <td>
          <?php if ($r['wp_admin']): ?>
            <span class="badge badge-blue">WordPress administrator</span>
          <?php elseif ($gc_self): ?>
            <?php echo esc_html( $roles[$r['role']] ?? $r['role'] ); ?>
          <?php else: ?>
          <form method="post" action="/admin/users/<?php echo (int)$r['id']; ?>/update" class="row">
            <?php echo wp_kses( csrf_field(), allowed_html() ); ?>
            <label class="sr-only" for="r<?php echo (int)$r['id']; ?>">Role</label>
            <select id="r<?php echo (int)$r['id']; ?>" name="role" class="w-160"><?php foreach ($roles as $k => $l): ?><option value="<?php echo esc_attr( $k ); ?>"<?php echo esc_html( $r['role'] === $k ? ' selected' : '' ); ?>><?php echo esc_html( $l ); ?></option><?php endforeach; ?></select>
            <label class="sr-only" for="s<?php echo (int)$r['id']; ?>">Status</label>
            <select id="s<?php echo (int)$r['id']; ?>" name="status" class="w-140"><option value="active"<?php echo esc_html( $r['status'] === 'active' ? ' selected' : '' ); ?>>Active</option><option value="disabled"<?php echo esc_html( $r['status'] === 'disabled' ? ' selected' : '' ); ?>>Disabled</option></select>
            <button class="btn btn-sm btn-save" type="submit">Save</button>
          </form>
          <?php endif; ?>
        </td>
        <td class="small"><?php if ($r['totp_enabled']): ?><span class="text-green strong">On</span><?php else: ?><?php echo esc_html( staff_2fa_required() ? 'At next password sign-in' : 'Off' ); ?><?php endif; ?></td>
        <td class="small nowrap"><?php echo $r['last_login_at'] ? esc_html(fmt_short($r['last_login_at'])) : 'Never'; ?></td>
        <td class="num"><?php if ($r['totp_enabled'] && !$gc_self): ?><form method="post" action="/admin/users/<?php echo (int)$r['id']; ?>/reset-2fa" class="inline-form" data-confirm="Reset this person's authenticator app?"><?php echo wp_kses( csrf_field(), allowed_html() ); ?><button class="btn btn-sm" type="submit">Reset 2-step</button></form><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</section>
<section class="card stack-sm small">
  <h2>What each role can do</h2>
  <p><strong>WordPress administrator:</strong> everything, including settings, staff, the email log and the audit log.</p>
  <p><strong>Manager:</strong> events, venues, tickets, discounts, <?php echo feature('approvals') ? 'approvals, ' : ''; ?>bookings, refunds, reports and check-in.</p>
  <p><strong>Check-in staff:</strong> the door scanner only.</p>
  <p class="muted">Disabling someone here blocks their WordPress sign-in and ends their sessions.</p>
</section>
