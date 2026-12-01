<?php

namespace AltiProfil\Elevation;

class ProfileParams
{
    /** Earth's circumference at the equator, in meters: no profile is longer. */
    const MAX_DISTANCE = 40075017;

    /** @var float */
    private $p1Lon;
    /** @var float */
    private $p1Lat;
    /** @var float */
    private $p2Lon;
    /** @var float */
    private $p2Lat;
    /** @var int */
    private $sampling;
    /** @var float */
    private $distance;

    /**
     * @throws InvalidRequestException when a value is missing or out of range
     */
    public function __construct($p1Lon, $p1Lat, $p2Lon, $p2Lat, $sampling, $distance)
    {
        // WGS 84 coordinates. is_numeric() alone accepts "1e999" (INF), which
        // would end up as "inf" in the SQL or in the IGN URL.
        foreach (array($p1Lon, $p2Lon) as $lon) {
            if (!self::isNumberInRange($lon, -180, 180)) {
                throw new InvalidRequestException('Wrong lon/lat values');
            }
        }
        foreach (array($p1Lat, $p2Lat) as $lat) {
            if (!self::isNumberInRange($lat, -90, 90)) {
                throw new InvalidRequestException('Wrong lon/lat values');
            }
        }
        // sampling/distance are only meaningful for the IGN provider, but they
        // are validated unconditionally: a single, provider-agnostic contract.
        if (!is_numeric($sampling) ||  (int) $sampling < 1) {
            throw new InvalidRequestException('Wrong sampling value');
        }
        // Between 0 and the Earth's circumference: INF would make json_encode
        // fail and the server answer an empty body.
        if (!self::isNumberInRange($distance, 0, self::MAX_DISTANCE)) {
            throw new InvalidRequestException('Wrong distance value');
        }

        $this->p1Lon = (float) $p1Lon;
        $this->p1Lat = (float) $p1Lat;
        $this->p2Lon = (float) $p2Lon;
        $this->p2Lat = (float) $p2Lat;
        $this->sampling = (int) $sampling;
        $this->distance = (float) $distance;
    }

    public function getP1Lon()
    {
        return $this->p1Lon;
    }

    public function getP1Lat()
    {
        return $this->p1Lat;
    }

    public function getP2Lon()
    {
        return $this->p2Lon;
    }

    public function getP2Lat()
    {
        return $this->p2Lat;
    }

    public function getSampling()
    {
        return $this->sampling;
    }

    public function getDistance()
    {
        return $this->distance;
    }

    /**
     * Numeric, finite and within [min, max].
     */
    private static function isNumberInRange($value, $min, $max)
    {
        if (!is_numeric($value)) {
            return false;
        }
        $number = (float) $value;

        return is_finite($number) && $number >= $min && $number <= $max;
    }
}
