<?php

if (!isset($_SESSION['token'])) {
    header("Location: login.php");
    exit;
}

// Vérification de la session
if (!isset($_SESSION['client_token'])) {
    header('Location: login.php');
    exit;
}

$token  = $_SESSION['client_token'];
$nom    = $_SESSION['client_nom'];
$prenom = $_SESSION['client_prenom'];
$email  = $_SESSION['client_email'];

// ── Fonction appel API ──────────────────────────────────────
function apiGet(string $url, string $token): array {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Authorization: Bearer ' . $token,
        'Content-Type: application/json'
    ]);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode === 401) {
        // Token expiré ou invalide → déconnexion
        session_destroy();
        header('Location: login.php');
        exit;
    }

    return json_decode($response, true) ?? [];
}

// ── Récupération des données ───────────────────────────────
$devisData    = apiGet('http://localhost:8000/api/devis.php', $token);
$facturesData = apiGet('http://localhost:8000/api/factures.php', $token);

$devis    = $devisData['devis']    ?? [];
$factures = $facturesData['factures'] ?? [];

// ── Helpers ────────────────────────────────────────────────
function statutBadgeDevis(string $statut): string {
    return match($statut) {
        'valide'     => '<span class="badge bg-success">Validé</span>',
        'refuse'     => '<span class="badge bg-danger">Refusé</span>',
        'en_attente' => '<span class="badge bg-warning text-dark">En attente</span>',
        'expire'     => '<span class="badge bg-secondary">Expiré</span>',
        default      => '<span class="badge bg-secondary">' . htmlspecialchars($statut) . '</span>',
    };
}

function statutBadgeFacture(string $statut): string {
    return match($statut) {
        'payee'    => '<span class="badge bg-success">Payée</span>',
        'emise'    => '<span class="badge bg-primary">Émise</span>',
        'annulee'  => '<span class="badge bg-danger">Annulée</span>',
        default    => '<span class="badge bg-secondary">' . htmlspecialchars($statut) . '</span>',
    };
}

function formatDate(?string $date): string {
    if (!$date) return '<span class="text-muted">—</span>';
    return date('d/m/Y', strtotime($date));
}

function formatMontant(float $montant): string {
    return number_format($montant, 2, ',', ' ') . ' €';
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mon Espace Client</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <style>
        body { background-color: #f4f6fb; }
        .navbar-brand { font-weight: 700; letter-spacing: 0.5px; }
        .navbar {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%) !important;
            box-shadow: 0 2px 15px rgba(102,126,234,0.3);
        }
        .welcome-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            border-radius: 16px;
        }
        .stat-card {
            border: none;
            border-radius: 12px;
            box-shadow: 0 2px 15px rgba(0,0,0,0.08);
            transition: transform 0.2s;
        }
        .stat-card:hover { transform: translateY(-3px); }
        .section-card {
            border: none;
            border-radius: 12px;
            box-shadow: 0 2px 15px rgba(0,0,0,0.08);
        }
        .section-title {
            font-weight: 700;
            font-size: 1.1rem;
            color: #333;
        }
        .table th { font-weight: 600; color: #555; font-size: 0.85rem; text-transform: uppercase; letter-spacing: 0.5px; }
        .table td { vertical-align: middle; }
        .icon-circle {
            width: 48px; height: 48px;
            border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            font-size: 1.2rem;
        }
        .empty-state { color: #aaa; }
    </style>
</head>
<body>

<!-- Navbar -->
<nav class="navbar navbar-dark">
    <div class="container">
        <span class="navbar-brand">
            <i class="fas fa-motorcycle me-2"></i>Mon Espace Client
        </span>
        <div class="d-flex align-items-center gap-3">
            <span class="text-white small">
                <i class="fas fa-user me-1"></i>
                <?= htmlspecialchars($prenom . ' ' . $nom) ?>
            </span>
            <a href="logout.php" class="btn btn-outline-light btn-sm">
                <i class="fas fa-sign-out-alt me-1"></i> Déconnexion
            </a>
        </div>
    </div>
</nav>

<div class="container py-4">

    <!-- Carte de bienvenue -->
    <div class="card welcome-card mb-4 p-4">
        <div class="d-flex align-items-center gap-3">
            <div class="icon-circle bg-white bg-opacity-25">
                <i class="fas fa-user text-white fa-lg"></i>
            </div>
            <div>
                <h4 class="mb-0 fw-bold">Bonjour, <?= htmlspecialchars($prenom) ?> 👋</h4>
                <p class="mb-0 opacity-75 small"><?= htmlspecialchars($email) ?></p>
            </div>
        </div>
    </div>

    <!-- Stats -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3">
            <div class="card stat-card p-3 text-center">
                <div class="text-primary fw-bold fs-2"><?= count($devis) ?></div>
                <div class="text-muted small">Devis</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card stat-card p-3 text-center">
                <div class="text-success fw-bold fs-2"><?= count(array_filter($devis, fn($d) => $d['statut'] === 'valide')) ?></div>
                <div class="text-muted small">Devis validés</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card stat-card p-3 text-center">
                <div class="text-info fw-bold fs-2"><?= count($factures) ?></div>
                <div class="text-muted small">Factures</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card stat-card p-3 text-center">
                <div class="text-warning fw-bold fs-2"><?= count(array_filter($factures, fn($f) => $f['statut'] === 'emise')) ?></div>
                <div class="text-muted small">Factures en attente</div>
            </div>
        </div>
    </div>

    <!-- Devis -->
    <div class="card section-card mb-4">
        <div class="card-body">
            <h5 class="section-title mb-3">
                <i class="fas fa-file-alt text-primary me-2"></i>Mes Devis
            </h5>
            <?php if (empty($devis)): ?>
                <div class="text-center py-4 empty-state">
                    <i class="fas fa-inbox fa-2x mb-2"></i>
                    <p class="mb-0">Aucun devis pour le moment.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>Numéro</th>
                                <th>Véhicule</th>
                                <th>Prix final</th>
                                <th>Remise</th>
                                <th>Statut</th>
                                <th>Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($devis as $d): ?>
                            <tr>
                                <td><span class="fw-semibold text-primary"><?= htmlspecialchars($d['numero_devis']) ?></span></td>
                                <td>
                                    <i class="fas fa-<?= $d['type_vehicule'] === 'moto' ? 'motorcycle' : 'circle' ?> text-muted me-1"></i>
                                    <?= htmlspecialchars($d['marque_vehicule'] . ' ' . $d['modele_vehicule']) ?>
                                </td>
                                <td class="fw-semibold"><?= formatMontant((float)$d['prix_final']) ?></td>
                                <td>
                                    <?php if ($d['remise'] > 0): ?>
                                        <span class="badge bg-success-subtle text-success">-<?= $d['remise'] ?>%</span>
                                    <?php else: ?>
                                        <span class="text-muted">—</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= statutBadgeDevis($d['statut']) ?></td>
                                <td class="text-muted small"><?= formatDate($d['date_creation']) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Factures -->
    <div class="card section-card">
        <div class="card-body">
            <h5 class="section-title mb-3">
                <i class="fas fa-file-invoice-dollar text-success me-2"></i>Mes Factures
            </h5>
            <?php if (empty($factures)): ?>
                <div class="text-center py-4 empty-state">
                    <i class="fas fa-inbox fa-2x mb-2"></i>
                    <p class="mb-0">Aucune facture pour le moment.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>Numéro</th>
                                <th>Véhicule</th>
                                <th>Montant HT</th>
                                <th>TVA</th>
                                <th>Montant TTC</th>
                                <th>Statut</th>
                                <th>Émise le</th>
                                <th>Payée le</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($factures as $f): ?>
                            <tr>
                                <td><span class="fw-semibold text-success"><?= htmlspecialchars($f['numero_facture']) ?></span></td>
                                <td>
                                    <i class="fas fa-<?= $f['type_vehicule'] === 'moto' ? 'motorcycle' : 'circle' ?> text-muted me-1"></i>
                                    <?= htmlspecialchars($f['marque_vehicule'] . ' ' . $f['modele_vehicule']) ?>
                                </td>
                                <td><?= formatMontant((float)$f['montant_ht']) ?></td>
                                <td><?= $f['tva'] ?>%</td>
                                <td class="fw-semibold"><?= formatMontant((float)$f['montant_ttc']) ?></td>
                                <td><?= statutBadgeFacture($f['statut']) ?></td>
                                <td class="text-muted small"><?= formatDate($f['date_emission']) ?></td>
                                <td class="text-muted small"><?= formatDate($f['date_paiement']) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
