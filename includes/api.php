<?php
declare(strict_types=1);

namespace Gatecraft\Api;

if (!defined('ABSPATH')) exit;

/*
 * The functions other plugins may call (connection version GATECRAFT_API, see gatecraft.php). Everything else in
 * Gatecraft is internal and may change in any release. Rules:
 *  - Nothing here is removed or changed in a way that breaks a caller without raising GATECRAFT_API.
 *  - An add-on checks defined('GATECRAFT_API') && GATECRAFT_API >= the version it was written for, and switches its
 *    link to Gatecraft off quietly when that is not true.
 *  - Together with the hooks listed in extend.php, these are the whole connection.
 *
 * Version 1 (WF.2026.7.2.0):
 *   version()                 int      the connection version of this Gatecraft
 *   refuse($message)          never    stop a booking with a message for the buyer (from gatecraft_checkout_verify)
 *   booking($id)              ?array   a booking: id, reference, status, event_id, event_title, user_id, buyer_name, buyer_email
 *   url($path, $query)        string   a Gatecraft address, for example '/account' or, for staff, '/admin/orders'
 */

function version(): int
{
    return (int)GATECRAFT_API;
}

/** Stops a booking with this message (plain text) for the buyer. Only for use inside gatecraft_checkout_verify. */
function refuse(string $message): never
{
    \Gatecraft\fail($message);
}

/** A booking, or null when there is none with this id. Only these fields are part of the connection. */
function booking(int $id): ?array
{
    $o = \Gatecraft\get_order($id, false);
    if (!$o) return null;
    return [
        'id' => (int)$o['id'],
        'reference' => (string)$o['reference'],
        'status' => (string)$o['status'],
        'event_id' => $o['event_id'] === null ? null : (int)$o['event_id'],
        'event_title' => (string)($o['event_title'] ?? ''),
        'user_id' => empty($o['user_id']) ? null : (int)$o['user_id'],
        'buyer_name' => (string)$o['buyer_name'],
        'buyer_email' => (string)$o['buyer_email'],
    ];
}

/** A Gatecraft address on this site. Paths starting with /admin open in wp-admin. */
function url(string $path = '/', array $query = []): string
{
    return \Gatecraft\url($path, $query);
}
