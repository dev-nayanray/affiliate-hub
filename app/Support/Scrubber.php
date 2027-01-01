<?php

namespace App\Support;

/** Removes tokens, keys and passwords from anything about to be logged. */
class Scrubber
{
    private const SECRET_NAMES = '(authorization|auth_token|authtoken|access_token|refresh_token|token|api_key|apikey|key|secret|client_secret|password|signature|sid)';

    public static function text(string $text): string
    {
        $text = preg_replace('/(Bearer|Basic)\s+[A-Za-z0-9\-\._~\+\/=]+/i', '$1 [removed]', $text);
        $text = preg_replace('/(["\']?'.self::SECRET_NAMES.'["\']?\s*[:=]\s*["\']?)[^"\'&\s,}]+/i', '$1[removed]', $text);

        return $text;
    }

    public static function url(string $url): string
    {
        $url = preg_replace('/([?&]'.self::SECRET_NAMES.'=)[^&#]*/i', '$1[removed]', $url);
        // Impact puts the Account SID in the path.
        $url = preg_replace('#(/Mediapartners/)[^/?]+#i', '$1[sid]', $url);

        return $url;
    }

    public static function array(array $data): array
    {
        $clean = [];
        foreach ($data as $key => $value) {
            if (is_string($key) && preg_match('/^'.self::SECRET_NAMES.'$/i', $key)) {
                $clean[$key] = '[removed]';
            } elseif (is_array($value)) {
                $clean[$key] = self::array($value);
            } elseif (is_string($value)) {
                $clean[$key] = self::text($value);
            } else {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }
}
