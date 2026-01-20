<?php
require 'vendor/autoload.php';

use Telegram\Bot\Api;

$token = getenv('TELEGRAM_BOT_TOKEN');
if (!$token) {
    error_log("Bot Token not set!");
    exit;
}

$telegram = new Api($token);

echo "Bot polling started...\n";

$lastUpdateId = 0;

while (true) {
    try {
        $updates = $telegram->getUpdates(['offset' => $lastUpdateId + 1, 'timeout' => 30]);

        foreach ($updates as $update) {
            $lastUpdateId = $update->getUpdateId();
            
            $message = $update->getMessage();
            if (!$message) continue;

            $chatId = $message->getChat()->getId();
            $text = $message->getText();
            $username = $message->getFrom()->getUsername() ?? 'User';

            // Load Users
            $usersFile = 'users.json';
            $users = json_decode(file_get_contents($usersFile), true) ?? [];

            // Basic Command Handling
            if ($text === '/start') {
                // Check if user exists
                $userExists = false;
                foreach($users as $u) {
                    if($u['telegram_id'] == $chatId) $userExists = true;
                }

                if(!$userExists) {
                    $newUser = [
                        'username' => $username,
                        'telegram_id' => $chatId,
                        'password' => '123456', // Default password for web login
                        'balance' => 100,
                        'spins' => 5,
                        'history' => []
                    ];
                    $users[] = $newUser;
                    file_put_contents($usersFile, json_encode($users, JSON_PRETTY_PRINT));
                    $response = "Welcome! Your web account is created.\nUsername: $username\nPassword: 123456";
                } else {
                    $response = "Welcome back, $username! Visit the web app to spin.";
                }

                $telegram->sendMessage(['chat_id' => $chatId, 'text' => $response]);
            }
        }
    } catch (Exception $e) {
        error_log("Polling Error: " . $e->getMessage());
        sleep(5); // Wait before retrying
    }
}