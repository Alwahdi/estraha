<?php

namespace App\Services;

class TmdbService
{
    private $apiKey;
    private $cacheDir;
    private $imageBaseUrl = 'https://image.tmdb.org/t/p/w500'; // Or w342 for smaller size

    public function __construct()
    {
        // Get API Key from settings
        $db = \App\Core\Database::getInstance()->getConnection();
        $stmt = $db->query("SELECT value FROM settings WHERE key = 'tmdb_api_key'");
        $this->apiKey = $stmt->fetchColumn();

        $this->cacheDir = __DIR__ . '/../../storage/cache/tmdb';
        if (!is_dir($this->cacheDir)) {
            @mkdir($this->cacheDir, 0775, true);
        }
    }

    public function getPoster($folderName)
    {
        if (empty($this->apiKey)) {
            return null; // Feature disabled or no key
        }

        // 1. Check Cache
        $cacheKey = md5($folderName);
        $cacheFile = $this->cacheDir . '/' . $cacheKey . '.json';

        if (file_exists($cacheFile)) {
            // Valid for 1 month
            if (time() - filemtime($cacheFile) < 2592000) {
                $data = json_decode(file_get_contents($cacheFile), true);
                return $data['poster_path'] ? $this->imageBaseUrl . $data['poster_path'] : null;
            }
        }

        // 2. Clean Name
        $cleanName = $this->cleanFolderName($folderName);
        if (empty($cleanName)) return null;

        // 3. Search TMDB
        $result = $this->searchTmdb($cleanName);

        // 4. Cache Result
        if ($result) {
            file_put_contents($cacheFile, json_encode($result));
            return $result['poster_path'] ? $this->imageBaseUrl . $result['poster_path'] : null;
        } else {
            // Cache empty result to avoid hitting API repeatedly for unknown folders
            file_put_contents($cacheFile, json_encode(['poster_path' => null]));
        }

        return null;
    }

    private function cleanFolderName($name)
    {
        // 1. Remove stuff in brackets like [1080p] or (2024)
        $name = preg_replace('/[\[\(].*?[\]\)]/', '', $name);
        
        // 2. Remove common tags if they are not in brackets
        // 2. Remove common tags if they are not in brackets
        $tags = ['1080p', '720p', '4k', '2160p', 'bluray', 'web-dl', 'hdtv', 'x264', 'x265', 'hevc', 'aac', 'ac3', 'dts'];
        foreach ($tags as $tag) {
            $name = str_ireplace($tag, '', $name);
        }

        // 2.1 Remove extensions explicitly (safe regex at end of string)
        $exts = ['mp4', 'mkv', 'avi', 'mov', 'wmv', 'flv', 'webm', 'mpeg', 'mpg', 'm4v', 'ts', 'iso', 'dat'];
        $name = preg_replace('/\.(' . implode('|', $exts) . ')$/i', '', $name);

        // 3. Remove Season/Episode patterns (S01E01, 1x01, etc)
        $name = preg_replace('/[Ss]\d{1,2}[Ee]\d{1,2}/', '', $name);
        $name = preg_replace('/\d{1,2}x\d{1,2}/', '', $name);

        // 4. Replace dots and underscores with spaces
        $name = str_replace(['.', '_'], ' ', $name);

        // 5. Trim and remove extra spaces
        return trim(preg_replace('/\s+/', ' ', $name));
    }

    public function getInfo($folderName, $detailed = false)
    {
        if (empty($this->apiKey)) {
            return ['found' => false, 'error' => 'API Key missing']; 
        }

        $cacheKey = md5('info_' . $folderName . ($detailed ? '_full' : ''));
        $cacheFile = $this->cacheDir . '/' . $cacheKey . '.json';

        if (file_exists($cacheFile)) {
            if (time() - filemtime($cacheFile) < 2592000) {
                return json_decode(file_get_contents($cacheFile), true);
            }
        }

        $cleanName = $this->cleanFolderName($folderName);
        if (empty($cleanName)) return ['found' => false, 'error' => 'Invalid name'];

        $result = $this->searchTmdb($cleanName);

        if ($result) {
            $data = [
                'found' => true,
                'id' => $result['id'],
                'type' => $result['media_type'] ?? 'movie',
                'title' => $result['title'] ?? $result['name'] ?? 'Unknown',
                'original_title' => $result['original_title'] ?? $result['original_name'] ?? '',
                'overview' => $result['overview'] ?? '',
                'poster' => $result['poster_path'] ? $this->imageBaseUrl . $result['poster_path'] : null,
                'backdrop' => $result['backdrop_path'] ? 'https://image.tmdb.org/t/p/w1280' . $result['backdrop_path'] : null,
                'rating' => $result['vote_average'] ?? 0,
                'vote_count' => $result['vote_count'] ?? 0,
                'release_date' => $result['release_date'] ?? $result['first_air_date'] ?? '',
                'genres' => [], 
                'cast' => []
            ];

            if ($detailed) {
                $details = $this->getDetails($result['id'], $data['type']);
                if ($details) {
                     $data['genres'] = array_map(function($g) { return $g['name']; }, $details['genres'] ?? []);
                     $cast = $details['credits']['cast'] ?? [];
                     $data['cast'] = array_slice(array_map(function($c) {
                         return [
                             'name' => $c['name'],
                             'character' => $c['character'],
                             'profile' => $c['profile_path'] ? 'https://image.tmdb.org/t/p/w185' . $c['profile_path'] : null
                         ];
                     }, $cast), 0, 10);
                }
            }

            file_put_contents($cacheFile, json_encode($data));
            return $data;
        } else {
            $data = ['found' => false, 'error' => 'Not found'];
            file_put_contents($cacheFile, json_encode($data));
            return $data;
        }
    }

    private function getDetails($id, $type)
    {
        $url = "https://api.themoviedb.org/3/{$type}/{$id}?api_key={$this->apiKey}&language=ar-SA&append_to_response=credits";
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 3);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        
        $response = curl_exec($ch);
        curl_close($ch);
        
        return $response ? json_decode($response, true) : null;
    }

    private function searchTmdb($query)
    {
        $url = "https://api.themoviedb.org/3/search/multi?api_key={$this->apiKey}&language=ar-SA&query=" . urlencode($query) . "&page=1&include_adult=false";
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 3);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        
        $response = curl_exec($ch);
        curl_close($ch);

        if ($response) {
            $data = json_decode($response, true);
            if (!empty($data['results'])) {
                foreach ($data['results'] as $item) {
                     // Prefer items with poster, but take first legitimate result
                    if (!empty($item['poster_path']) || !empty($item['backdrop_path'])) {
                        return $item; 
                    }
                }
                // Fallback to first item if no images found
                return $data['results'][0] ?? null;
            }
        }
        return null;
    }
}
