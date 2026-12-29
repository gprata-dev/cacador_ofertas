<?php 

class TelegramClient
{
    private string $token;
    private string $chatId;
    private array $chatIds;

    /**
     * Initializes the Telegram client with the bot configuration.
     * 
     * @param array $config             Bot settings and optional telegram_chat_ids and notify_private alert settings.
     * 
     * @throws InvalidArgumentException If an alert ID is empty or no destination is active.
     */
    public function __construct(array $config)
    {
        $this->token   = $config['token'];
        $this->chatId  = $config['chat_id'];
        $this->chatIds = ($config['notify_private'] ?? true) ? [$this->chatId] : [];

        foreach ($config['telegram_chat_ids'] ?? [] as $chatId) {
            $chatId = trim((string) $chatId);
            if ($chatId === '') throw new InvalidArgumentException('Os IDs dos chats do Telegram não podem estar vazios');

            $this->chatIds[] = $chatId;
        }

        $this->chatIds = array_values(array_unique($this->chatIds));
        if ($this->chatIds === []) throw new InvalidArgumentException('Configure telegram_chat_ids ou habilite notify_private');
    }

    /**
     * Retrieves the configured alert destinations, including the private chat when enabled.
     *
     * @return string[] Unique chat IDs or public usernames.
     */
    public function getChatIds(): array
    {
        return $this->chatIds;
    }

    /**
     * Sends to the private chat or, for alerts, the configured destinations.
     * 
     * @param string $message String message to send
     * @param bool $disablePreview Whether to hide link previews for this message
     * @param bool $alertAllChats  Whether to use alert destinations and respect notify_private.
     * @return array          Array with status and return
     */
    public function sendMessage(string $message, bool $disablePreview = false, bool $alertAllChats = false): array
    {
        if (!$alertAllChats) return $this->sendToChat($this->chatId, $message, $disablePreview);

        $errors = [];
        foreach ($this->chatIds as $chatId) {
            $result = $this->sendToChat($chatId, $message, $disablePreview);
            if ($result['status'] === 'error') $errors[] = "[CHAT {$chatId}] " . $result['return'];
        }

        if ($errors !== []) return ['status' => 'error', 'return' => implode("\n", $errors)];

        return ['status' => 'success', 'return' => "\n[OK TELEGRAM] Mensagem enviada com sucesso!\n"];
    }

    /**
     * Sends to one chat so callers can persist delivery independently.
     * Retries transport failures, HTTP 429 and server errors up to three times in total.
     * Uses 2s and 4s delays, respecting a longer Telegram retry_after when provided.
     *
     * @param string $chatId The destination chat ID or public username.
     * @param string $message The message to send.
     * @param bool $disablePreview Whether to hide link previews.
     * @return array{status: string, return: string} The delivery result.
     */
    public function sendToChat(string $chatId, string $message, bool $disablePreview = false): array
    {
        $url  = "https://api.telegram.org/bot{$this->token}/sendMessage";
        $data = [
            'chat_id'                  => $chatId,
            'text'                     => $message,
            'parse_mode'               => 'HTML',
            'link_preview_options'     => json_encode(['is_disabled' => $disablePreview])
        ];

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        
        $result   = false;
        $httpCode = 0;
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $result   = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

            if ($result !== false && $httpCode === 200) return ['status' => 'success', 'return' => "\n[OK TELEGRAM] Mensagem enviada com sucesso\n"];

            $retry = $result === false || $httpCode === 429 || $httpCode >= 500;
            if (!$retry || $attempt === 3) break;

            $delay = 2 ** $attempt;
            if ($result !== false && $httpCode === 429) {
                $response = json_decode($result, true);
                $delay    = max($delay, (int) ($response['parameters']['retry_after'] ?? 0));
            }

            echo "[TELEGRAM] Falha no envio ao chat {$chatId}. Reenviando em {$delay} segundos...\n";
            sleep($delay);
        }

        if ($result === false) return ['status' => 'error', 'return' => "\n[FALHA TELEGRAM] cURL falhou: " . curl_error($ch) . "\n"];

        return ['status' => 'error', 'return'   => "\n[FALHA TELEGRAM] API rejeitou o envio (Código {$httpCode}): {$result}\n"];
    }

    /**
     * Retrieves bot updates and reports transport, API or response errors to the console.
     * 
     * @param int    $offset Last processed message ID
     * @return array         Bot updates, or an empty array when no updates exist or the request fails.
     */
    public function getUpdates(int $offset = 0): array
    {
        $url = "https://api.telegram.org/bot{$this->token}/getUpdates?offset={$offset}&timeout=5";
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if ($response === false) {
            echo "[FALHA TELEGRAM - UPDATES] cURL falhou: " . curl_error($ch) . "\n";
            return [];
        }
        if ($httpCode !== 200) {
            echo "[FALHA TELEGRAM - UPDATES] HTTP {$httpCode}: {$response}\n";
            return [];
        }

        $data = json_decode($response, true);
        if (($data['ok'] ?? false) !== true || !is_array($data['result'] ?? null)) {
            echo "[FALHA TELEGRAM - UPDATES] Resposta inválida da API\n";
            return [];
        }

        return $data['result'];
    }
}