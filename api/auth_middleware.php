<?php
/**
 * auth_middleware.php
 * Inclure ce fichier en tête de chaque route protégée.
 *
 * Il vérifie le header  Authorization: Bearer <token>
 * et retourne le $clientId si valide, sinon répond 401 et exit.
 *
 * Usage dans une route :
 *   require_once __DIR__ . '/auth_middleware.php';
 *   $clientId = authenticate();
 */

function authenticate(): int
{
    // Lecture du header Authorization
    $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? '';

    // Certains serveurs mettent le header dans REDIRECT_HTTP_AUTHORIZATION
    if (empty($authHeader) && isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
        $authHeader = $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
    }

    if (empty($authHeader) || !str_starts_with($authHeader, 'Bearer ')) {
        http_response_code(401);
        echo json_encode([
            'success' => false,
            'message' => 'Token manquant. Ajoutez le header : Authorization: Bearer <token>'
        ]);
        exit;
    }

    $token = trim(substr($authHeader, 7));

    if (empty($token)) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Token vide.']);
        exit;
    }

    // Connexion BDD
    require_once __DIR__ . '/../app/config/db.php';
    $pdo = Db::seConnecterBdd();

    // Vérification du token : existe, non révoqué, non expiré
    $stmt = $pdo->prepare("
        SELECT id_client
        FROM token_client
        WHERE token    = :token
          AND revoque  = 0
          AND expire_le > NOW()
        LIMIT 1
    ");
    $stmt->bindValue(':token', $token);
    $stmt->execute();
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        http_response_code(401);
        echo json_encode([
            'success' => false,
            'message' => 'Token invalide ou expiré. Veuillez vous authentifier à nouveau via POST /api/authenticate.'
        ]);
        exit;
    }

    return (int) $row['id_client'];
}
