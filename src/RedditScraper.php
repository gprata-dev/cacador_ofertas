<?php

class RedditScraper
{
    private string $url = 'http://reddit_http:8080/posts';
    private array $config;

    /**
     * Initializes the scraper with the Reddit session settings.
     *
     * @param array $config Optional cookie and user_agent settings.
     */
    public function __construct(array $config = [])
    {
        $this->config = $config;
    }

    /**
     * Fetches FreeGameFindings HTML through the internal HTTP service and extracts eligible posts.
     *
     * @return array<int, array{app_id: string, title: string, link: string}> Up to five eligible posts from the last 24 hours, oldest first.
     * 
     * @throws RuntimeException If transport fails, the HTTP status is not 200 or no valid post data is found.
     */
    public function searchFreeGames(): array
    {
        $ch = curl_init($this->url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => 25,
            CURLOPT_ENCODING       => '',
            CURLOPT_USERAGENT      => $this->config['user_agent'] ?? '',
            CURLOPT_COOKIE         => $this->config['cookie'] ?? '',
        ]);

        $html = curl_exec($ch);
        if ($html === false) throw new RuntimeException('Falha no cliente HTTP do Reddit: ' . curl_error($ch));

        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($httpCode !== 200) {
            throw new RuntimeException("Erro HTTP {$httpCode} ao ler o HTML do Reddit. Confira a sessão em config/reddit.php e o acesso a partir do servidor", $httpCode);
        }

        return $this->extractData($html);
    }

    /**
     * Extracts valid FreeGameFindings posts and filters the five newest candidates.
     * Excludes posts older than 24 hours and blacklisted titles or hostnames.
     *
     * @param string $html Reddit HTML containing shreddit-post elements.
     *
     * @return array<int, array{app_id: string, title: string, link: string}> Eligible posts ordered from oldest to newest.
     * 
     * @throws RuntimeException If no valid FreeGameFindings posts are found.
     */
    private function extractData(string $html): array
    {
        $previousErrors = libxml_use_internal_errors(true);
        $dom            = new DOMDocument();
        try {
            $dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrors);
        }

        $posts = (new DOMXPath($dom))->query('//shreddit-post');
        $candidates = [];
        foreach ($posts as $post) {
            if (!$post instanceof DOMElement) continue;
            if (strtolower($post->getAttribute('subreddit-prefixed-name')) !== 'r/freegamefindings') continue;

            $id        = $post->getAttribute('id');
            $title     = trim($post->getAttribute('post-title'));
            $url       = $post->getAttribute('content-href');
            $timestamp = strtotime($post->getAttribute('created-timestamp'));

            if (!preg_match('/\At3_([a-z0-9]+)\z/i', $id, $matches) || $title === '' || $timestamp === false) continue;
            $encodedUrl = preg_replace_callback('/[^\x00-\x7F]+/', fn(array $m): string => rawurlencode($m[0]), $url);
            if (!preg_match('~\Ahttps?://~i', $url) || filter_var($encodedUrl, FILTER_VALIDATE_URL) === false) continue;

            $candidates[$id] = [
                'app_id'    => $matches[1],
                'title'     => $title,
                'link'      => $url,
                'timestamp' => $timestamp,
            ];
        }

        if ($candidates === []) throw new RuntimeException('O HTML do Reddit não contém posts do FreeGameFindings');

        usort($candidates, fn(array $a, array $b): int => $b['timestamp'] <=> $a['timestamp']);
        $regexTitle = '/(Exiled Giveaways|FGF Giveaway|FGF Mod Post)/i';
        $regexUrl   = '/(givee\.club|gleam\.io|alienwarearena|mmobomb)/i';
        $results    = [];
        foreach (array_reverse(array_slice($candidates, 0, 5)) as $post) {
            if ($post['timestamp'] < time() - 86400) continue;
            
            $host = parse_url($post['link'], PHP_URL_HOST) ?? '';
            if (preg_match($regexTitle, $post['title']) || preg_match($regexUrl, $host)) continue;

            unset($post['timestamp']);
            $results[] = $post;
        }

        return $results;
    }
}