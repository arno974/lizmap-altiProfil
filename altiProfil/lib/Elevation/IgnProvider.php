<?php

namespace AltiProfil\Elevation;

/**
 * Elevation from the IGN Géoplateforme altimetry REST API.
 */
class IgnProvider implements ProviderInterface
{
    /** IGN Géoplateforme altimetry REST base. */
    const SERVICE_URL = 'https://data.geopf.fr/altimetrie/1.0/calcul/alti/rest';

    /** IGN resource id, https://data.geopf.fr/altimetrie/resources */
    const RESOURCE_ID = 'ign_rge_alti_wld';

    /** IGN caps a "fast" elevationLine response at 150 samples. */
    const MAX_SAMPLING = 150;

    /** IGN rejects a line with less than 2 samples (HTTP 400). */
    const MIN_SAMPLING = 2;

    /**
     * Below this, the value is not an elevation: IGN returns -99999 where there
     * is no data (sea, outside coverage), and near the coast it interpolates
     * between -99999 and the relief (e.g. -95859.39). No emerged land lies
     * below -1000 m, so everything under this threshold is "no data".
     */
    const NO_DATA_THRESHOLD = -1000;

    /** @var \AltiProfil\AltiConfig */
    protected $config;

    public function __construct(\AltiProfil\AltiConfig $config)
    {
        $this->config = $config;
    }

    public function getElevation($lon, $lat)
    {
        $url = $this->buildUrl('/elevation.json', array(
            'lon' => $lon,
            'lat' => $lat,
            'resource' => self::RESOURCE_ID,
        ));

        $response = $this->fetchJson($url);
        if (!isset($response->elevations[0]->z)) {
            throw new ServiceException('IGN returned an unexpected elevation response');
        }

        // Normalized to the same shape as the database provider so the front
        // reads data['elevations'][0]['z'] regardless of the backend.
        return array('elevations' => array(array('z' => self::normalizeElevation($response->elevations[0]->z))));
    }

    public function getProfile(ProfileParams $profilParams)
    {
        $sampling = max(self::MIN_SAMPLING, min(self::MAX_SAMPLING, $profilParams->getSampling()));

        $url = $this->buildUrl('/elevationLine.json', array(
            'lon' => $profilParams->getP1Lon().'|'.$profilParams->getP2Lon(),
            'lat' => $profilParams->getP1Lat().'|'.$profilParams->getP2Lat(),
            'sampling' => $sampling,
            'resource' => self::RESOURCE_ID,
        ));

        $response = $this->fetchJson($url);
        if (!isset($response->elevations) || !is_array($response->elevations)) {
            throw new ServiceException('IGN returned an unexpected profile response');
        }

        $x = self::distanceAxis(count($response->elevations), $profilParams->getDistance());
        $y = array();
        $customdata = array();
        foreach ($response->elevations as $point) {
            $y[] = self::normalizeElevation($point->z);
            $customdata[] = array(array('lon' => $point->lon, 'lat' => $point->lat));
        }

        return array(array(
            'x' => $x,
            'y' => $y,
            'customdata' => $customdata,
            'srid' => 4326,
            'altisource' => $this->config->getAltisource(),
            'source' => 'IGN',
        ));
    }

    /**
     * IGN elevation -> float, or null when there is no data (same contract as
     * the database provider: the chart shows a gap instead of plunging).
     *
     * Public and static so it can be unit tested without the IGN service.
     *
     * @param mixed $z value read from the IGN response
     *
     * @return null|float
     */
    public static function normalizeElevation($z)
    {
        if ($z === null || !is_numeric($z) || (float) $z < self::NO_DATA_THRESHOLD) {
            return null;
        }

        return (float) $z;
    }

    /**
     * Distance of each sample along the line: n samples span n-1 intervals,
     * so the first one is at 0 and the last one exactly on the distance.
     *
     * Public and static so it can be unit tested without the IGN service.
     *
     * @param int   $count    number of samples returned by IGN
     * @param float $distance length of the line, in meters
     *
     * @return float[]
     */
    public static function distanceAxis($count, $distance)
    {
        if ($count < 1) {
            return array();
        }
        if ($count === 1) {
            return array(0.0);
        }
        $step = (float) $distance / ($count - 1);
        $x = array();
        for ($i = 0; $i < $count; $i++) {
            $x[] = $i * $step;
        }

        return $x;
    }

    /**
     * Build a full IGN URL
     */
    private function buildUrl($path, array $parameters)
    {
        return self::SERVICE_URL.$path.'?'.http_build_query($parameters, '', '&');
    }

    /**
     * @return object the decoded JSON body
     *
     * @throws ServiceException on transport error, non-200 status or invalid JSON
     */
    private function fetchJson($url)
    {
        list($body, $mime, $code) = \Lizmap\Request\Proxy::getRemoteData($url);

        if ($code != 200) {
            throw new ServiceException('IGN request failed (HTTP '.$code.')');
        }

        $decoded = json_decode($body);
        if ($decoded === null) {
            throw new ServiceException('IGN returned an invalid JSON body');
        }

        return $decoded;
    }
}
