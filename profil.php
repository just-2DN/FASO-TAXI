<?php
declare(strict_types=1);

session_start();
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/security.php';

if (empty($_SESSION['id'])) {
    header('Location: connexion.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    app_verify_csrf();
    $nom = $_POST['nom'] ?? null;
    $prenom = $_POST['prenom'] ?? null;
    $telephone = $_POST['telephone'] ?? null;
    $email = $_POST['email'] ?? '';

    if (
        !is_string($nom) || trim($nom) === '' || mb_strlen(trim($nom), 'UTF-8') > 100
        || !is_string($prenom) || trim($prenom) === '' || mb_strlen(trim($prenom), 'UTF-8') > 100
        || !is_string($telephone) || !preg_match('/^[0-9+ ]{8,20}$/D', trim($telephone))
        || !is_string($email)
        || ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email, 'UTF-8') > 150))
    ) {
        $message = 'Vérifiez les informations du profil.';
    } else {
        $update = $pdo->prepare(
            'UPDATE utilisateurs SET nom = :nom, prenom = :prenom, telephone = :telephone, email = :email '
            . 'WHERE id_utilisateur = :id'
        );
        try {
            $update->execute([
                'nom' => trim($nom),
                'prenom' => trim($prenom),
                'telephone' => trim($telephone),
                'email' => $email === '' ? null : trim($email),
                'id' => (int) $_SESSION['id'],
            ]);
            $message = 'Profil mis à jour.';
        } catch (PDOException $exception) {
            if (($exception->errorInfo[1] ?? null) !== 1062) {
                throw $exception;
            }
            $message = 'Ce numéro ou e-mail est déjà utilisé.';
        }
    }
}

$query = $pdo->prepare('SELECT id_utilisateur, nom, prenom, telephone, email, role FROM utilisateurs WHERE id_utilisateur = ?');
$query->execute([(int) $_SESSION['id']]);
$user = $query->fetch(PDO::FETCH_ASSOC);
if ($user === false) {
    session_destroy();
    header('Location: connexion.php');
    exit;
}

function profile_e($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
$isAdministrator = in_array($user['role'], ['administrateur', 'administrateur_secours'], true);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mon profil</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body>
<header class="entete">
    <h1>Mon profil</h1>
    <nav class="menu">
        <?php if ($user['role'] === 'client'): ?>
            <a href="client/reserver_taxi.php">Réserver un taxi</a>
            <a href="client/envoyer_colis.php">Envoyer un colis</a>
            <a href="client/mes_reservations.php">Mes réservations</a>
            <a href="client/mes_colis.php">Mes colis</a>
            <a href="client/paiement.php">Paiements</a>
        <?php elseif ($user['role'] === 'chauffeur'): ?>
            <a href="chauffeur/demandes.php">Demandes</a>
            <a href="chauffeur/course.php">Mes courses</a>
        <?php elseif ($user['role'] === 'livreur'): ?>
            <a href="livreur/demandes.php">Demandes de livraison</a>
            <a href="livreur/livraison.php">Mes livraisons</a>
        <?php elseif ($isAdministrator): ?>
            <a href="admin/index.php">Administration</a>
            <a href="admin/utilisateurs.php">Utilisateurs</a>
        <?php endif; ?>
        <form method="post" action="deconnexion.php">
            <input type="hidden" name="csrf_token" value="<?= profile_e(app_csrf_token()) ?>">
            <button type="submit" class="bouton bouton-secondaire">Se déconnecter</button>
        </form>
    </nav>
</header>
<main class="conteneur">
    <?php if (!empty($message)): ?><p class="message"><?= profile_e($message) ?></p><?php endif; ?>
    <form class="formulaire carte" method="post">
        <input type="hidden" name="csrf_token" value="<?= profile_e(app_csrf_token()) ?>">
        <div class="champ"><label for="nom">Nom</label><input type="text" id="nom" name="nom" maxlength="100" value="<?= profile_e($user['nom']) ?>" required></div>
        <div class="champ"><label for="prenom">Prénom</label><input type="text" id="prenom" name="prenom" maxlength="100" value="<?= profile_e($user['prenom']) ?>" required></div>
        <div class="champ"><label for="telephone">Téléphone</label><input type="tel" id="telephone" name="telephone" maxlength="20" value="<?= profile_e($user['telephone']) ?>" required></div>
        <div class="champ"><label for="email">E-mail</label><input type="email" id="email" name="email" maxlength="150" value="<?= profile_e($user['email']) ?>"></div>
        <button type="submit" class="bouton bouton-principal">Modifier</button>
    </form>
</main>
</body>
</html>
