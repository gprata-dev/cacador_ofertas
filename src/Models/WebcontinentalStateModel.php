<?php

namespace Models;

use PDO;
use Exception;

class WebcontinentalStateModel
{
    private PDO $db;

    /**
     * Initializes the model with a database connection.
     *
     * @param PDO $db Database connection.
     */
    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * Retrieves the current box state and successful deliveries by chat.
     *
     * @return array Associative array ['status' => 'success'|'error', 'return' => array|null|string].
     *               If successful, 'return' contains the state with decoded chat deliveries,
     *               or null when no state exists. Otherwise, it contains the error message.
     */
    public function getState(): array
    {
        $query = 'SELECT status, image_hash, notified_chats
                    FROM webcontinental_state
                    WHERE id = 1';

        try {
            $state = $this->db->query($query)->fetch(PDO::FETCH_ASSOC);
            if ($state) $state['notified_chats'] = json_decode($state['notified_chats'] ?? '[]', true, 512, JSON_THROW_ON_ERROR);

            return ['status' => 'success', 'return' => $state ?: null];
        } catch (Exception $e) {
            return ['status' => 'error', 'return' => 'getState ' . $e->getMessage()];
        }
    }

    /**
     * Persists the box state and successful deliveries together.
     *
     * @param string                    $status        The detected box status.
     * @param string                    $imageHash     The current image hash.
     * @param array<int|string, string> $notifiedChats Image hashes delivered by chat.
     * 
     * @return array The operation status and affected rows or error message.
     */
    public function saveState(string $status, string $imageHash, array $notifiedChats): array
    {
        $query = 'INSERT INTO webcontinental_state (id, status, image_hash, notified_chats) 
                    VALUES (1, :status, :image_hash, :notified_chats)
                    ON DUPLICATE KEY UPDATE status = :status,
                    image_hash = :image_hash,
                    notified_chats = :notified_chats';
        try {
            $stmt = $this->db->prepare($query);
            $stmt->bindValue(':status', $status);
            $stmt->bindValue(':image_hash', $imageHash);
            $stmt->bindValue(':notified_chats', json_encode($notifiedChats, JSON_THROW_ON_ERROR));
            $stmt->execute();
            
            return ['status' => 'success', 'return' => $stmt->rowCount()];
        } catch (Exception $e) {
            return ['status' => 'error', 'return' => 'saveState ' . $e->getMessage()];
        }
    }
}
