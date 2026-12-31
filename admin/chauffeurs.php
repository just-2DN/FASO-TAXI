<?php
require_once __DIR__ . '/_bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    admin_verify_csrf();

    try {
        $numeroPermisInput = $_POST['numero_permis'] ?? null;
        $dateValiditeInput = $_POST['date_validite_permis'] ?? null;
        if (!is_string($numeroPermisInput) || !is_string($dateValiditeInput)) {
            throw new InvalidArgumentException('Les informations du permis sont invalides.');
        }
        $numeroPermis = trim($numeroPermisInput);
        $dateValidite = trim($dateValiditeInput);

        if ($numeroPermis === '' || strlen($numeroPermis) > 50) {
            throw new InvalidArgumentException('Le numéro de permis est obligatoire (50 caractères maximum).');
        }
        $availability = $_POST['statut_disponibilite'] ?? 'indisponible';
        if (!is_string($availability) || !in_array($availability, ['disponible', 'indisponible'], true)) {
            throw new InvalidArgumentException('Statut de disponibilité invalide.');
        }
        $date = DateTime::createFromFormat('!Y-m-d', $dateValidite);
        if ($date === false || $date->format('Y-m-d') !== $dateValidite) {
            throw new InvalidArgumentException('La date de validité du permis est invalide.');
        }

        if (($_POST['action'] ?? '') === 'create') {
            $userId = filter_var($_POST['id_utilisateur'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($userId === false) {
                throw new InvalidArgumentException('Sélectionnez un compte chauffeur.');
            }

            $statement = $pdo->prepare(
                'INSERT INTO chauffeurs (id_utilisateur, numero_permis, date_validite_permis, statut_disponibilite) '
                . 'SELECT u.id_utilisateur, :numero_permis, :date_validite_permis, :statut_disponibilite '
                . 'FROM utilisateurs u '
                . 'WHERE u.id_utilisateur = :id_utilisateur AND u.role = :role '
                . 'AND NOT EXISTS (SELECT 1 FROM chauffeurs ch WHERE ch.id_utilisateur = u.id_utilisateur)'
            );
            $statement->execute([
                'numero_permis' => $numeroPermis,
                'date_validite_permis' => $dateValidite,
                'statut_disponibilite' => $availability,
                'id_utilisateur' => $userId,
                'role' => 'chauffeur',
            ]);
            if ($statement->rowCount() !== 1) {
                throw new RuntimeException('Ce compte n’est pas un chauffeur ou possède déjà un profil administratif.');
            }
            admin_flash('Profil chauffeur enregistré.');
        } elseif (($_POST['action'] ?? '') === 'update') {
            $driverId = filter_var($_POST['id_chauffeur'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($driverId === false) {
                throw new InvalidArgumentException('Profil chauffeur invalide.');
            }

            $statement = $pdo->prepare(
                'UPDATE chauffeurs ch '
                . 'INNER JOIN utilisateurs u ON u.id_utilisateur = ch.id_utilisateur '
                . 'SET ch.numero_permis = :numero_permis, ch.date_validite_permis = :date_validite_permis, '
                . "ch.statut_disponibilite = CASE WHEN EXISTS (SELECT 1 FROM affectations_vehicules a "
                . "WHERE a.id_chauffeur = ch.id_chauffeur AND a.statut = 'active') "
                . "THEN 'occupe' ELSE :statut_disponibilite END "
                . 'WHERE ch.id_chauffeur = :id_chauffeur AND u.role = :role'
            );
            $statement->execute([
                'numero_permis' => $numeroPermis,
                'date_validite_permis' => $dateValidite,
                'statut_disponibilite' => $availability,
                'id_chauffeur' => $driverId,
                'role' => 'chauffeur',
            ]);
            if ($statement->rowCount() === 0) {
                $check = $pdo->prepare('SELECT id_chauffeur FROM chauffeurs WHERE id_chauffeur = :id');
                $check->execute(['id' => $driverId]);
                if ($check->fetchColumn() === false) {
                    throw new OutOfBoundsException('Profil chauffeur introuvable.');
                }
            }
            admin_flash('Profil chauffeur mis à jour.');
        } else {
            throw new InvalidArgumentException('Action inconnue.');
        }
    } catch (Throwable $exception) {
        admin_flash_exception($exception, 'Impossible d’enregistrer le profil chauffeur.');
    }

    header('Location: chauffeurs.php');
    exit;
}

$edit = null;
if (isset($_GET['edit'])) {
    $statement = $pdo->prepare(
        'SELECT ch.id_chauffeur, ch.id_utilisateur, ch.numero_permis, ch.date_validite_permis, ch.statut_disponibilite, '
        . 'u.nom, u.prenom, u.telephone '
        . 'FROM chauffeurs ch INNER JOIN utilisateurs u ON u.id_utilisateur = ch.id_utilisateur '
        . 'WHERE ch.id_chauffeur = :id AND u.role = :role'
    );
    $statement->execute(['id' => (int) $_GET['edit'], 'role' => 'chauffeur']);
    $edit = $statement->fetch() ?: null;
}

$driversStatement = $pdo->prepare(
    'SELECT u.id_utilisateur, u.nom, u.prenom, u.telephone, '
    . 'ch.id_chauffeur, ch.numero_permis, ch.date_validite_permis, ch.statut_disponibilite '
    . 'FROM utilisateurs u LEFT JOIN chauffeurs ch ON ch.id_utilisateur = u.id_utilisateur '
    . 'WHERE u.role = :role ORDER BY u.nom, u.prenom'
);
$driversStatement->execute(['role' => 'chauffeur']);
$drivers = $driversStatement->fetchAll();

$accountsStatement = $pdo->prepare(
    'SELECT u.id_utilisateur, u.nom, u.prenom, u.telephone '
    . 'FROM utilisateurs u LEFT JOIN chauffeurs ch ON ch.id_utilisateur = u.id_utilisateur '
    . "WHERE u.role = :role AND u.statut = 'actif' AND ch.id_chauffeur IS NULL ORDER BY u.nom, u.prenom"
);
$accountsStatement->execute(['role' => 'chauffeur']);
$availableAccounts = $accountsStatement->fetchAll();

admin_layout_start('Profils chauffeurs');
?>
<section class="panel">
    <h2><?= $edit ? 'Modifier le permis' : 'Ajouter les informations de permis' ?></h2>
    <p class="muted">Les comptes chauffeurs sont créés par le module commun. Ici, le membre 4 renseigne uniquement les informations nécessaires aux affectations.</p>
    <form method="post" class="form-grid">
        <input type="hidden" name="csrf_token" value="<?= h(admin_csrf_token()) ?>">
        <?php if ($edit): ?>
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="id_chauffeur" value="<?= h($edit['id_chauffeur']) ?>">
            <label>Chauffeur
                <input value="<?= h($edit['prenom'] . ' ' . $edit['nom'] . ' · ' . $edit['telephone']) ?>" readonly>
            </label>
        <?php else: ?>
            <input type="hidden" name="action" value="create">
            <label>Compte chauffeur
                <select name="id_utilisateur" required>
                    <option value="">Choisir un compte</option>
                    <?php foreach ($availableAccounts as $account): ?>
                        <option value="<?= h($account['id_utilisateur']) ?>"><?= h($account['prenom'] . ' ' . $account['nom'] . ' · ' . $account['telephone']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        <?php endif; ?>
        <label>Numéro de permis
            <input name="numero_permis" maxlength="50" required value="<?= h($edit['numero_permis'] ?? '') ?>">
        </label>
        <label>Date de validité du permis
            <input type="date" name="date_validite_permis" required value="<?= h($edit['date_validite_permis'] ?? '') ?>">
        </label>
        <label>Disponibilité
            <select name="statut_disponibilite" required>
                <option value="disponible" <?= ($edit['statut_disponibilite'] ?? 'indisponible') === 'disponible' ? 'selected' : '' ?>>Disponible</option>
                <option value="indisponible" <?= ($edit['statut_disponibilite'] ?? 'indisponible') === 'indisponible' ? 'selected' : '' ?>>Indisponible</option>
            </select>
        </label>
        <button type="submit"><?= $edit ? 'Enregistrer les modifications' : 'Créer le profil chauffeur' ?></button>
        <?php if ($edit): ?><a href="chauffeurs.php">Annuler</a><?php endif; ?>
    </form>
</section>

<section class="panel">
    <h2>Comptes chauffeurs</h2>
    <table>
        <thead><tr><th>Chauffeur</th><th>Téléphone</th><th>Permis</th><th>Validité</th><th>Disponibilité</th><th>Action</th></tr></thead>
        <tbody>
        <?php foreach ($drivers as $driver): ?>
            <tr>
                <td><?= h($driver['prenom'] . ' ' . $driver['nom']) ?></td>
                <td><?= h($driver['telephone']) ?></td>
                <td><?= h($driver['numero_permis'] ?? 'Profil à compléter') ?></td>
                <td><?= h($driver['date_validite_permis'] ?? '—') ?></td>
                <td><?= h($driver['statut_disponibilite'] ?? '—') ?></td>
                <td><?php if ($driver['id_chauffeur'] !== null): ?><a href="?edit=<?= h($driver['id_chauffeur']) ?>">Modifier</a><?php else: ?>À compléter<?php endif; ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$drivers): ?><tr><td colspan="6">Aucun compte chauffeur enregistré.</td></tr><?php endif; ?>
        </tbody>
    </table>
</section>
<?php admin_layout_end(); ?>
