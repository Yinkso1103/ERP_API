<?php
/**
 * POST /api/authenticate
 *
 * Body JSON attendu :
 *   { "email": "...", "password": "..." }
 *
 * Réponse succès (200) :
 *   { "success": true, "token": "...", "expire_le": "...", "client": { ... } }
 *
 * Réponse erreur (401 / 400) :
 *   { "success": false, "message": "..." }
 */

// ── Headers ────────────────────────────────────────────────
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

// Répondre aux pre-flight CORS
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// ── Méthode ────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Méthode non autorisée. Utilisez POST.']);
    exit;
}

// ── Lecture du body JSON ───────────────────────────────────
$body = file_get_contents('php://input');
$data = json_decode($body, true);

if (!$data || !isset($data['email'], $data['password'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Champs requis : email, password.']);
    exit;
}

$email    = trim($data['email']);
$password = trim($data['password']);

if (empty($email) || empty($password)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Email et mot de passe ne peuvent pas être vides.']);
    exit;
}

// ── Connexion BDD 
require_once __DIR__ . '/../app/config/db.php';

$pdo = Db::seConnecterBdd();

// ── Recherche du client par email 
$stmt = $pdo->prepare("
    SELECT id_client, nom, prenom, email, mot_de_passe, archive
    FROM client
    WHERE email = :email
    LIMIT 1
");
$stmt->bindValue(':email', $email);
$stmt->execute();
$client = $stmt->fetch(PDO::FETCH_ASSOC);

// Vérification : client existe + mot de passe correct + compte actif
if (!$client) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Email ou mot de passe incorrect.']);
    exit;
}

if (!password_verify($password, $client['mot_de_passe'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Email ou mot de passe incorrect.']);
    exit;
}

if ($client['archive'] == 1) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Ce compte est désactivé.']);
    exit;
}

// ── Génération du token ────────────────────────────────────
// Token = hash sha256 de données aléatoires + timestamp + id client
// Simple, lisible, suffisant pour un projet pédagogique
$tokenRaw  = $client['id_client'] . '|' . time() . '|' . bin2hex(random_bytes(32));
$token     = hash('sha256', $tokenRaw);
$expireAt  = date('Y-m-d H:i:s', strtotime('+24 hours'));

// ── Révocation des anciens tokens du client ────────────────
$stmt = $pdo->prepare("
    UPDATE token_client
    SET revoque = 1
    WHERE id_client = :id AND revoque = 0
");
$stmt->bindValue(':id', $client['id_client'], PDO::PARAM_INT);
$stmt->execute();

// ── Insertion du nouveau token ─────────────────────────────
$stmt = $pdo->prepare("
    INSERT INTO token_client (id_client, token, expire_le)
    VALUES (:id_client, :token, :expire_le)
");
$stmt->bindValue(':id_client', $client['id_client'], PDO::PARAM_INT);
$stmt->bindValue(':token',     $token);
$stmt->bindValue(':expire_le', $expireAt);
$stmt->execute();

// ── Réponse 
http_response_code(200);
echo json_encode([
    'success'   => true,
    'token'     => $token,
    'expire_le' => $expireAt,
    'client'    => [
        'id'     => $client['id_client'],
        'nom'    => $client['nom'],
        'prenom' => $client['prenom'],
        'email'  => $client['email'],
    ]
]);
