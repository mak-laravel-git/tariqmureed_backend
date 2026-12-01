<?php

namespace App\Support;

/**
 * The Google sign-in used to read Google Analytics, and the property whose figures are shown.
 */
final class AnalyticsCredentials extends GoogleCredentials
{
    protected const PREFIX = 'analyticsApi';

    /** The number of the GA4 property, which is not the "G-…" measurement ID the website's tag uses. */
    public static function propertyId(): string
    {
        return self::read('propertyId');
    }

    public static function saveProperty(string $propertyId): void
    {
        self::write('propertyId', $propertyId);
    }
}
