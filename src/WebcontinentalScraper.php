<?php

class WebcontinentalScraper
{
    private string $url = 'http://reddit_http:8080';
    private array $config;

    /**
     * Initializes the scraper with the Webcontinental browser settings.
     *
     * @param array $config Integration settings containing browser_data.
     */
    public function __construct(array $config = [])
    {
        $this->config = $config;
    }

    /**
     * Loads the campaign HTML without extracting product data.
     *
     * @return string           The campaign HTML.
     * 
     * @throws RuntimeException If the request fails or the response is empty or has no HTML.
     */
    public function fetchHtml(): string
    {
        $html = $this->request('/webcontinental');
        if (trim($html) === '' || stripos($html, '<html') === false) throw new RuntimeException('A Webcontinental retornou uma resposta vazia ou sem HTML.');

        return $html;
    }

    /**
     * Retrieves and validates the first box detected by the internal HTTP service.
     *
     * @return array            Box status, image hash, box count and recognized text.
     * 
     * @throws RuntimeException If browser_data is missing, the request fails or box data is invalid.
     * @throws JsonException    If the response is not valid JSON.
     */
    public function fetchFeaturedBox(): array
    {
        if (empty($this->config['browser_data'])) throw new RuntimeException('Configure browser_data em config/webcontinental.php.');

        $body = $this->request('/webcontinental/box', ['X-Webcontinental-Data: ' . $this->config['browser_data']]);
        $box  = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($box) || !in_array($box['status'] ?? '', ['available', 'expired', 'upcoming', 'unknown', 'empty'], true)) {
            throw new RuntimeException('O detector da Webcontinental retornou dados inválidos.');
        }
        if ($box['status'] !== 'empty' && !preg_match('/\A[a-f0-9]{64}\z/', $box['image_hash'] ?? '')) {
            throw new RuntimeException('O detector retornou uma imagem sem identificação.');
        }

        return $box;
    }

    /**
     * Sends a GET request to the internal HTTP service.
     *
     * @param string   $path    Endpoint path relative to the service URL.
     * @param string[] $headers Additional HTTP request headers.
     * 
     * @return string           The response body.
     * 
     * @throws RuntimeException If transport fails or the HTTP status is not 200.
     */
    private function request(string $path, array $headers = []): string
    {
        $ch = curl_init($this->url . $path);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => 75,
            CURLOPT_ENCODING       => '',
            CURLOPT_HTTPHEADER     => $headers,
        ]);

        $html = curl_exec($ch);
        if ($html === false) throw new RuntimeException('Falha no cliente HTTP da Webcontinental: ' . curl_error($ch));

        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($httpCode !== 200) throw new RuntimeException("Erro HTTP {$httpCode} ao consultar a Webcontinental.", $httpCode);
        
        return $html;
    }
}
