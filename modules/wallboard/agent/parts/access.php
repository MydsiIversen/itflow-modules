<?php

/*
 * Wallboard - which addresses may open TV links. Whatever is unclear is refused: an entry that can't be
 * read matches nothing, and a visitor whose address can't be trusted has none.
 */

/** An address or a range as it is kept, like 203.0.113.7/32 or 2001:db8::/64 - null when it is neither. */
function wallboardRange(string $text): ?string
{
    if (!preg_match('#^([0-9A-Fa-f:.]+)(?:/(\d{1,3}))?$#', trim($text), $m) || !($bin = @inet_pton($m[1]))) {
        return null;
    }
    $most = strlen($bin) * 8;
    $bits = isset($m[2]) ? intval($m[2]) : $most;
    return $bits > $most ? null : inet_ntop(wallboardMask($bin, $bits)) . "/$bits";
}

/** The first $bits of a packed address, the rest zero. */
function wallboardMask(string $bin, int $bits): string
{
    for ($i = 0; $i < strlen($bin); $i++) {
        $keep = max(0, min(8, $bits - $i * 8));
        $bin[$i] = chr(ord($bin[$i]) & (0xFF << (8 - $keep)) & 0xFF);
    }
    return $bin;
}

function wallboardInRange(string $address, string $range): bool
{
    $range = wallboardRange($range);
    $bin = @inet_pton($address);
    if ($range === null || !$bin) {
        return false;
    }
    [$network, $bits] = explode('/', $range);
    $network = inet_pton($network);
    return strlen($bin) === strlen($network) && wallboardMask($bin, intval($bits)) === $network;
}

/**
 * The visitor's address, found the way config.php says (CONST_GET_IP_METHOD), or null when that can't be trusted. Behind a proxy that config.php doesn't know
 * of, everybody has the proxy's address. And a proxy that adds to X-Forwarded-For instead of replacing it
 * passes on whatever address a visitor claims, which shows as more than one.
 */
function wallboardVisitor(): ?string
{
    $forwarded = array_filter(array_map('trim', explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''))));
    $method = defined('CONST_GET_IP_METHOD') ? CONST_GET_IP_METHOD : '';
    if ($method === 'HTTP_X_FORWARDED_FOR') {
        $address = count($forwarded) === 1 ? $forwarded[0] : '';
    } elseif ($method === 'HTTP_CF_CONNECTING_IP') {
        $address = (string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? '');
    } else {
        $address = !$forwarded || in_array($_SERVER['REMOTE_ADDR'], $forwarded, true) ? (string) $_SERVER['REMOTE_ADDR'] : '';
    }
    if (!filter_var($address, FILTER_VALIDATE_IP)) {
        return null;
    }
    // An IPv4 address may come written as IPv6
    return preg_match('/^::ffff:(\d+\.\d+\.\d+\.\d+)$/i', $address, $m) ? $m[1] : $address;
}

/** Whether a visitor may open TV links. With nothing on the list, nobody may. */
function wallboardAllowed(?string $address): bool
{
    global $mysqli;
    if ($address === null) {
        return false;
    }
    foreach (mysqli_fetch_all(mysqli_query($mysqli, 'SELECT address_range FROM mod_wallboard__addresses')) as [$range]) {
        if (wallboardInRange($address, $range)) {
            return true;
        }
    }
    return false;
}

/** An address for the screen. The public demo is open to anyone, so there it isn't shown in full. */
function wallboardShown(string $address): string
{
    return demoModeOn() ? preg_replace('/^([0-9a-f]+[.:][0-9a-f]+).*$/i', '$1…', $address) : preg_replace('#/(32|128)$#', '', $address);
}
