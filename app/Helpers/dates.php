<?php

declare(strict_types=1);

namespace App\Helpers;

if (!function_exists('parse_date')) {
    /** Parse a date string to Y-m-d, or null when invalid. */
    function parse_date(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }
        $value = trim($value);
        $dt = \DateTime::createFromFormat('Y-m-d', $value);
        if ($dt instanceof \DateTime && $dt->format('Y-m-d') === $value) {
            return $value;
        }
        return null;
    }
}

if (!function_exists('parse_datetime')) {
    /** Parse a datetime string (Y-m-d H:i[:s]) to normalized format, or null. */
    function parse_datetime(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }
        $value = trim($value);
        foreach (['Y-m-d H:i:s', 'Y-m-d\TH:i:s', 'Y-m-d H:i', 'Y-m-d\TH:i'] as $format) {
            $dt = \DateTime::createFromFormat($format, $value);
            if ($dt instanceof \DateTime) {
                $errors = \DateTime::getLastErrors();
                if (is_array($errors) && (($errors['warning_count'] ?? 0) > 0 || ($errors['error_count'] ?? 0) > 0)) {
                    continue;
                }
                return $dt->format('Y-m-d H:i:s');
            }
        }
        return null;
    }
}

if (!function_exists('utc_to_org')) {
    /** Convert a UTC datetime string into an organization-local datetime string. */
    function utc_to_org(string $utc, string $timezone): string
    {
        $dt = new \DateTime($utc, new \DateTimeZone('UTC'));
        $dt->setTimezone(new \DateTimeZone($timezone));
        return $dt->format('Y-m-d H:i:s');
    }
}

if (!function_exists('org_to_utc')) {
    /** Convert an organization-local datetime string into UTC. */
    function org_to_utc(string $local, string $timezone): string
    {
        $dt = new \DateTime($local, new \DateTimeZone($timezone));
        $dt->setTimezone(new \DateTimeZone('UTC'));
        return $dt->format('Y-m-d H:i:s');
    }
}

if (!function_exists('org_today')) {
    function org_today(string $timezone): string
    {
        $dt = new \DateTime('now', new \DateTimeZone($timezone));
        return $dt->format('Y-m-d');
    }
}

if (!function_exists('time_diff_minutes')) {
    /** Minutes between two H:i:s times; supports crossing midnight (end < start). */
    function time_diff_minutes(string $start, string $end): int
    {
        [$sh, $sm, $ss] = array_pad(explode(':', $start), 3, '0');
        [$eh, $em, $es] = array_pad(explode(':', $end), 3, '0');
        $startMin = ((int)$sh) * 60 + (int)$sm;
        $endMin = ((int)$eh) * 60 + (int)$em;
        $diff = $endMin - $startMin;
        if ($diff < 0) {
            $diff += 1440; // crosses midnight
        }
        return $diff;
    }
}
