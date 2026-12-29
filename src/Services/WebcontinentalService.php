<?php

namespace Services;

use Models\WebcontinentalStateModel;
use RuntimeException;
use TelegramClient;

class WebcontinentalService
{
    private WebcontinentalStateModel $model;
    private TelegramClient $alertTelegram;

    /**
     * Initializes the Webcontinental notification service.
     *
     * @param WebcontinentalStateModel $model         Model for box state and notification deliveries.
     * @param TelegramClient           $alertTelegram Telegram client with the configured alert destinations.
     */
    public function __construct(WebcontinentalStateModel $model, TelegramClient $alertTelegram)
    {
        $this->model         = $model;
        $this->alertTelegram = $alertTelegram;
    }

    /**
     * Processes the box state and sends pending alerts to each configured chat.
     * Records successful deliveries and resets them for upcoming or expired boxes.
     * Empty or unknown results preserve the stored state.
     *
     * @param array $box Box data containing status and image_hash (null for an empty result).
     * 
     * @return void
     * 
     * @throws RuntimeException If reading or saving the state fails, or an alert cannot be delivered.
     */
    public function processBox(array $box): void
    {
        $labels = [
            'available' => 'liberada',
            'upcoming'  => 'aguardando liberação',
            'expired'   => 'expirada',
            'unknown'   => 'indeterminada',
            'empty'     => 'lista vazia'
        ];
        $status = $box['status'];
        echo '[WEBCONTINENTAL] Primeira caixa: ' . $labels[$status] . ".\n";
        if (in_array($status, ['empty', 'unknown'], true)) return;

        $response = $this->model->getState();
        if ($response['status'] === 'error') throw new RuntimeException('[ERRO BANCO] ' . $response['return']);
        $state = $response['return'];
        $hash  = $box['image_hash'];

        if ($status === 'available') {
            $message    = "🚨 <b>CAIXA LIBERADA NA WEBCONTINENTAL!</b>\n\n";
            $message   .= 'https://www.webcontinental.com.br/caixa-misteriosa';
            $chatHashes = $state['notified_chats'] ?? [];
            $errors     = [];

            foreach ($this->alertTelegram->getChatIds() as $chatId) {
                if (($chatHashes[$chatId] ?? null) === $hash) continue;

                $sent = $this->alertTelegram->sendToChat($chatId, $message);
                if ($sent['status'] === 'error') {
                    $errors[] = "[FALHA TELEGRAM - CHAT {$chatId}] " . $sent['return'];
                    continue;
                }

                $chatHashes[$chatId] = $hash;
                $saved               = $this->model->saveState($status, $hash, $chatHashes);
                if ($saved['status'] === 'error') throw new RuntimeException('[ERRO BANCO] ' . $saved['return']);
                echo "[WEBCONTINENTAL] Alerta de liberação enviado ao chat {$chatId}.\n";
            }
            if ($errors !== []) throw new RuntimeException(implode("\n", $errors));
            return;
        }
        if ((($state['status'] ?? null) === $status) && (($state['image_hash'] ?? null) === $hash) && (empty($state['notified_chats']))) return;

        $saved = $this->model->saveState($status, $hash, []);
        if ($saved['status'] === 'error') throw new RuntimeException('[ERRO BANCO] ' . $saved['return']);
    }
}
