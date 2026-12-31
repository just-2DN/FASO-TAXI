<?php
declare(strict_types=1);

session_start();
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/security.php';

if (
    empty($_SESSION['id'])
    || !in_array(($_SESSION['role'] ?? ''), ['administrateur', 'administrateur_secours'], true)
) {
    header('Location: ../connexion.php');
    exit;
}

$message = '';
$roles = ['client', 'chauffeur', 'livreur'];
$statuses = ['actif', 'inactif', 'bloque'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    app_verify_csrf();
    $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $role = $_POST['role'] ?? null;
    $status = $_POST['statut'] ?? null;

    if ($id === false || $id === (int) $_SESSION['id']) {
        $message = 'Identifiant invalide ou modification de votre propre compte interdite.';
    } elseif (!is_string($role) || !in_array($role, $roles, true)) {
        $message = 'Rôle non autorisé.';
    } elseif (!is_string($status) || !in_array($status, $statuses, true)) {
        $message = 'Statut non autorisé.';
    } else {
        $statement = $pdo->prepare(
            'UPDATE utilisateurs SET role = :role, statut = :statut '
            . 'WHERE id_utilisateur = :id AND role NOT IN ("administrateur", "administrateur_secours")'
        );
        $statement->execute(['role' => $role, 'statut' => $status, 'id' => $id]);
        $message = $statement->rowCount() === 1
            ? 'Compte mis à jour.'
            : 'Aucun compte modifiable trouvé.';
    }
}

$users = $pdo->query(
    'SELECT id_utilisateur, nom, prenom, telephone, email, role, statut '
    . 'FROM utilisateurs ORDER BY nom, prenom'
)->fetchAll(PDO::FETCH_ASSOC);

function admin_user_e($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestion des utilisateurs</title>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>
    <header class="entete">
        <h1>Gestion des utilisateurs</h1>
        <nav class="menu"><a href="index.php">Administration</a><a href="../profil.php">Mon profil</a></nav>
    </header>
    <main class="conteneur">
        <?php if ($message !== ''): ?>
            <p class="message"><?= admin_user_e($message) ?></p>
        <?php endif; ?>
        <table class="tableau">
            <thead><tr><th>Nom</th><th>Téléphone</th><th>E-mail</th><th>Rôle</th><th>Statut</th><th>Actions</th></tr></thead>
            <tbody>
            <?php foreach ($users as $user): ?>
                <tr>
                    <td><?= admin_user_e($user['prenom'] . ' ' . $user['nom']) ?></td>
                    <td><?= admin_user_e($user['telephone']) ?></td>
                    <td><?= admin_user_e($user['email'] ?: '—') ?></td>
                    <td><?= admin_user_e($user['role']) ?></td>
                    <td><?= admin_user_e($user['statut']) ?></td>
                    <td>
                    <?php if (
                        (int) $user['id_utilisateur'] !== (int) $_SESSION['id']
                        && !in_array($user['role'], ['administrateur', 'administrateur_secours'], true)
                    ): ?>
                        <form class="formulaire-action" method="post">
                            <input type="hidden" name="id" value="<?= admin_user_e($user['id_utilisateur']) ?>">
                            <input type="hidden" name="csrf_token" value="<?= admin_user_e(app_csrf_token()) ?>">
                            <select name="role" aria-label="Rôle">
                                <?php foreach ($roles as $role): ?>
                                    <option value="<?= admin_user_e($role) ?>" <?= $user['role'] === $role ? 'selected' : '' ?>><?= admin_user_e($role) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <select name="statut" aria-label="Statut">
                                <?php foreach ($statuses as $status): ?>
                                    <option value="<?= admin_user_e($status) ?>" <?= $user['statut'] === $status ? 'selected' : '' ?>><?= admin_user_e($status) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button class="bouton bouton-principal" type="submit">Enregistrer</button>
                        </form>
                    <?php else: ?>
                        Compte protégé
                    <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </main>
</body>
</html>
