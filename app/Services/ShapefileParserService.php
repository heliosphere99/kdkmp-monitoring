<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use RuntimeException;
use ZipArchive;

class ShapefileParserService
{
    /**
     * Parse uploaded ZIP (containing .shp/.dbf/.prj/.shx/.cpg), multiple shapefile files, or GeoJSON.
     */
    public function parseUploadedFiles(array $files): array
    {
        $shpBytes = null;
        $dbfBytes = null;
        $prjText = null;
        $geoJsonBytes = null;

        /** @var UploadedFile $file */
        foreach ($files as $file) {
            if (! $file instanceof UploadedFile || ! $file->isValid()) {
                continue;
            }
            $ext = strtolower($file->getClientOriginalExtension());
            $raw = file_get_contents($file->getRealPath());

            if ($ext === 'zip') {
                $zip = new ZipArchive();
                if ($zip->open($file->getRealPath()) !== true) {
                    throw new RuntimeException('Gagal membuka arsip ZIP shapefile.');
                }
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $name = $zip->getNameIndex($i);
                    if (str_starts_with(basename($name), '._') || str_contains($name, '__MACOSX')) {
                        continue;
                    }
                    $innerExt = strtolower(pathinfo($name, PATHINFO_EXTENSION));
                    if ($innerExt === 'shp' && $shpBytes === null) {
                        $shpBytes = $zip->getFromIndex($i);
                    } elseif ($innerExt === 'dbf' && $dbfBytes === null) {
                        $dbfBytes = $zip->getFromIndex($i);
                    } elseif ($innerExt === 'prj' && $prjText === null) {
                        $prjText = $zip->getFromIndex($i);
                    } elseif (in_array($innerExt, ['geojson', 'json'], true) && $geoJsonBytes === null) {
                        $geoJsonBytes = $zip->getFromIndex($i);
                    }
                }
                $zip->close();
            } elseif ($ext === 'shp') {
                $shpBytes = $raw;
            } elseif ($ext === 'dbf') {
                $dbfBytes = $raw;
            } elseif ($ext === 'prj') {
                $prjText = $raw;
            } elseif (in_array($ext, ['geojson', 'json'], true)) {
                $geoJsonBytes = $raw;
            }
        }

        if ($shpBytes !== null) {
            return $this->parseShapefileBytes($shpBytes, $dbfBytes, $prjText);
        }

        if ($geoJsonBytes !== null) {
            return $this->parseGeoJson($geoJsonBytes);
        }

        throw new RuntimeException('Tidak ditemukan file .shp, .zip berisi shapefile, atau .geojson yang valid.');
    }

    public function parseShapefileBytes(string $shp, ?string $dbf = null, ?string $prj = null): array
    {
        if (strlen($shp) < 100) {
            throw new RuntimeException('File .shp tidak valid (ukuran terlalu kecil).');
        }

        $header = unpack('Ncode/x20/Nlen/Vver/Vtype/dxmin/dymin/dxmax/dymax', substr($shp, 0, 100));
        if (! $header || (int) $header['code'] !== 9994) {
            throw new RuntimeException('Header file .shp tidak valid (bukan format ESRI Shapefile).');
        }

        $dbfRecords = $dbf ? $this->parseDbfBytes($dbf) : [];
        $features = [];
        $allRings = [];

        $pos = 100;
        $recIndex = 0;
        $totalLen = strlen($shp);

        while ($pos + 8 <= $totalLen) {
            $recHdr = unpack('Nnum/Nlen', substr($shp, $pos, 8));
            $pos += 8;
            $bodyLen = (int) $recHdr['len'] * 2;
            if ($bodyLen <= 0 || $pos + $bodyLen > $totalLen) {
                break;
            }
            $body = substr($shp, $pos, $bodyLen);
            $pos += $bodyLen;

            $shapeType = unpack('Vtype', substr($body, 0, 4))['type'] ?? 0;
            // Support Polygon (5), PolygonZ (15), PolygonM (25)
            if (in_array((int) $shapeType, [5, 15, 25], true) && strlen($body) >= 44) {
                $meta = unpack('Vtype/dxmin/dymin/dxmax/dymax/VnumParts/VnumPoints', substr($body, 0, 44));
                $numParts = (int) $meta['numParts'];
                $numPoints = (int) $meta['numPoints'];

                $parts = array_values(unpack("V{$numParts}", substr($body, 44, 4 * $numParts)));
                $ptsOffset = 44 + (4 * $numParts);

                $rings = [];
                for ($p = 0; $p < $numParts; $p++) {
                    $start = $parts[$p];
                    $end = ($p + 1 < $numParts) ? $parts[$p + 1] : $numPoints;
                    $ring = [];
                    for ($i = $start; $i < $end; $i++) {
                        $off = $ptsOffset + ($i * 16);
                        if ($off + 16 > strlen($body)) {
                            break;
                        }
                        $pt = unpack('dx/dy', substr($body, $off, 16));
                        $ring[] = [round((float) $pt['x'], 8), round((float) $pt['y'], 8)];
                    }
                    if (count($ring) >= 3) {
                        if ($ring[0] !== end($ring)) {
                            $ring[] = $ring[0];
                        }
                        $rings[] = $ring;
                        $allRings[] = $ring;
                    }
                }

                if (! empty($rings)) {
                    $props = $dbfRecords[$recIndex] ?? [];
                    $features[] = [
                        'type' => 'Feature',
                        'properties' => $props,
                        'geometry' => [
                            'type' => 'Polygon',
                            'coordinates' => $rings,
                        ],
                    ];
                }
            }
            $recIndex++;
        }

        if (empty($features) || empty($allRings)) {
            throw new RuntimeException('Shapefile tidak memuat geometri Polygon yang valid.');
        }

        $geoJson = [
            'type' => 'FeatureCollection',
            'features' => $features,
        ];

        return $this->buildResultFromGeoJson($geoJson, $allRings[0], $features[0]['properties'] ?? [], $prj);
    }

    public function parseGeoJson(string $raw): array
    {
        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            throw new RuntimeException('File GeoJSON tidak valid.');
        }

        $ring = null;
        $props = [];
        if (($decoded['type'] ?? '') === 'FeatureCollection') {
            $first = $decoded['features'][0] ?? null;
            $props = $first['properties'] ?? [];
            $geom = $first['geometry'] ?? [];
            $ring = ($geom['type'] ?? '') === 'MultiPolygon'
                ? ($geom['coordinates'][0][0] ?? null)
                : ($geom['coordinates'][0] ?? null);
        } elseif (($decoded['type'] ?? '') === 'Feature') {
            $props = $decoded['properties'] ?? [];
            $geom = $decoded['geometry'] ?? [];
            $ring = ($geom['type'] ?? '') === 'MultiPolygon'
                ? ($geom['coordinates'][0][0] ?? null)
                : ($geom['coordinates'][0] ?? null);
        } elseif (($decoded['type'] ?? '') === 'Polygon') {
            $ring = $decoded['coordinates'][0] ?? null;
        }

        if (! is_array($ring) || count($ring) < 3) {
            throw new RuntimeException('GeoJSON tidak memuat koordinat Polygon.');
        }

        return $this->buildResultFromGeoJson($decoded, $ring, $props);
    }

    private function buildResultFromGeoJson(array $geoJson, array $primaryRing, array $props, ?string $prj = null): array
    {
        [$centroidLat, $centroidLng] = $this->computePolygonCentroid($primaryRing);
        $computedAreaM2 = $this->computeGeodesicAreaM2($primaryRing);
        $perimeterM = $this->computePerimeterM($primaryRing);

        $dbfArea = null;
        foreach (['LUAS_M2', 'LUAS', 'AREA_M2', 'AREA'] as $k) {
            if (! empty($props[$k]) && is_numeric($props[$k])) {
                $dbfArea = (float) $props[$k];
                break;
            }
        }

        $luasM2 = round($dbfArea ?: $computedAreaM2, 2);

        $lngs = array_column($primaryRing, 0);
        $lats = array_column($primaryRing, 1);

        $meta = [
            'pemrakarsa' => $props['PEMRAKARSA'] ?? $props['NAMA'] ?? null,
            'kegiatan' => $props['KEGIATAN'] ?? null,
            'keterangan' => $props['KETERANGAN'] ?? null,
            'alamat' => $props['ALAMAT'] ?? null,
            'desa' => $props['DESA'] ?? null,
            'kecamatan' => $props['KECAMATAN'] ?? null,
            'kota' => $props['KOTA'] ?? null,
            'provinsi' => $props['PROVINSI'] ?? null,
            'kode_pos' => $props['KODE_POS'] ?? null,
            'catatan' => $props['CATATAN'] ?? null,
            'luas_m2' => $luasM2,
            'luas_terhitung_m2' => round($computedAreaM2, 2),
            'keliling_m' => round($perimeterM, 2),
            'jumlah_titik' => count($primaryRing),
            'bbox' => [
                'min_lat' => round(min($lats), 7),
                'max_lat' => round(max($lats), 7),
                'min_lng' => round(min($lngs), 7),
                'max_lng' => round(max($lngs), 7),
            ],
            'crs' => ($prj && str_contains($prj, 'WGS')) ? 'WGS 84 (EPSG:4326)' : 'WGS 84',
        ];

        return [
            'centroid_lat' => round($centroidLat, 7),
            'centroid_lng' => round($centroidLng, 7),
            'luas_m2' => $luasM2,
            'keliling_m' => round($perimeterM, 2),
            'geojson' => json_encode($geoJson, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'meta' => $meta,
        ];
    }

    private function parseDbfBytes(string $dbf): array
    {
        if (strlen($dbf) < 32) {
            return [];
        }

        $hdr = unpack('Cver/C3date/VnumRec/vhdrLen/vrecLen', substr($dbf, 0, 12));
        $numRec = (int) $hdr['numRec'];
        $hdrLen = (int) $hdr['hdrLen'];
        $recLen = (int) $hdr['recLen'];

        $fields = [];
        for ($off = 32; $off + 32 <= $hdrLen; $off += 32) {
            $firstByte = ord($dbf[$off]);
            if ($firstByte === 0x0D) {
                break;
            }
            $f = unpack('A11name/A1type/x4/Clen/Cdec', substr($dbf, $off, 32));
            $fields[] = [
                'name' => trim($f['name']),
                'type' => $f['type'],
                'len' => (int) $f['len'],
            ];
        }

        $records = [];
        for ($r = 0; $r < $numRec; $r++) {
            $rowStart = $hdrLen + ($r * $recLen);
            if ($rowStart + $recLen > strlen($dbf)) {
                break;
            }
            $rowRaw = substr($dbf, $rowStart, $recLen);
            if ($rowRaw[0] === '*') {
                continue; // deleted record
            }
            $cursor = 1;
            $row = [];
            foreach ($fields as $fld) {
                $val = trim(substr($rowRaw, $cursor, $fld['len']));
                $cursor += $fld['len'];
                $row[$fld['name']] = mb_check_encoding($val, 'UTF-8') ? $val : mb_convert_encoding($val, 'UTF-8', 'ISO-8859-1');
            }
            $records[] = $row;
        }

        return $records;
    }

    private function computePolygonCentroid(array $ring): array
    {
        $n = count($ring);
        if ($n < 3) {
            return [(float) ($ring[0][1] ?? 0), (float) ($ring[0][0] ?? 0)];
        }

        $signedArea = 0.0;
        $cx = 0.0;
        $cy = 0.0;

        for ($i = 0; $i < $n - 1; $i++) {
            $x0 = (float) $ring[$i][0];
            $y0 = (float) $ring[$i][1];
            $x1 = (float) $ring[$i + 1][0];
            $y1 = (float) $ring[$i + 1][1];
            $cross = ($x0 * $y1) - ($x1 * $y0);
            $signedArea += $cross;
            $cx += ($x0 + $x1) * $cross;
            $cy += ($y0 + $y1) * $cross;
        }

        $signedArea *= 0.5;
        if (abs($signedArea) < 1e-14) {
            $lngs = array_column($ring, 0);
            $lats = array_column($ring, 1);
            return [array_sum($lats) / $n, array_sum($lngs) / $n];
        }

        return [$cy / (6.0 * $signedArea), $cx / (6.0 * $signedArea)];
    }

    private function computeGeodesicAreaM2(array $ring): float
    {
        $n = count($ring);
        if ($n < 3) {
            return 0.0;
        }

        $earthRadius = 6378137.0;
        $area = 0.0;
        for ($i = 0; $i < $n - 1; $i++) {
            $lon1 = deg2rad((float) $ring[$i][0]);
            $lat1 = deg2rad((float) $ring[$i][1]);
            $lon2 = deg2rad((float) $ring[$i + 1][0]);
            $lat2 = deg2rad((float) $ring[$i + 1][1]);
            $area += ($lon2 - $lon1) * (2.0 + sin($lat1) + sin($lat2));
        }

        return abs($area * $earthRadius * $earthRadius / 2.0);
    }

    private function computePerimeterM(array $ring): float
    {
        $n = count($ring);
        $earthRadius = 6371000.0;
        $total = 0.0;

        for ($i = 0; $i < $n - 1; $i++) {
            $lat1 = deg2rad((float) $ring[$i][1]);
            $lon1 = deg2rad((float) $ring[$i][0]);
            $lat2 = deg2rad((float) $ring[$i + 1][1]);
            $lon2 = deg2rad((float) $ring[$i + 1][0]);
            $dLat = $lat2 - $lat1;
            $dLon = $lon2 - $lon1;
            $a = sin($dLat / 2) ** 2 + cos($lat1) * cos($lat2) * sin($dLon / 2) ** 2;
            $total += $earthRadius * 2 * atan2(sqrt($a), sqrt(1 - $a));
        }

        return $total;
    }
}
