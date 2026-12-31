<?php
require_once __DIR__ . '/_bootstrap.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    admin_verify_csrf();
    try {
        $action = $_POST['action'] ?? '';
        if ($action === 'create') {
            $vehicleService->create($_POST);
            admin_flash('Véhicule ajouté.');
        } elseif ($action === 'update') {
            $vehicleId = filter_var($_POST['id_vehicule'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($vehicleId === false) {
                throw new InvalidArgumentException('Identifiant de véhicule invalide.');
            }
            $vehicleService->update($vehicleId, $_POST);
            admin_flash('Véhicule modifié.');
        } else {
            throw new InvalidArgumentException('Action inconnue.');
        }
    } catch (Throwable $e) { admin_flash_exception($e, 'Impossible d’enregistrer le véhicule.'); }
    header('Location: vehicules.php'); exit;
}
$vehicleRepository = new VehicleRepository($pdo);
$rows = $vehicleRepository->findAll();
$edit = isset($_GET['edit']) ? $vehicleRepository->findById((int)$_GET['edit']) : null;
$editHasActiveAssignment = $edit !== null && $vehicleRepository->hasActiveAssignment((int) $edit['id_vehicule']);
admin_layout_start('Gestion des véhicules');
?>
<section class="panel"><h2><?= $edit ? 'Modifier le véhicule' : 'Ajouter un véhicule' ?></h2>
<form method="post" class="form-grid"><input type="hidden" name="csrf_token" value="<?= h(admin_csrf_token()) ?>"><input type="hidden" name="action" value="<?= $edit ? 'update' : 'create' ?>"><input type="hidden" name="id_vehicule" value="<?= h($edit['id_vehicule'] ?? '') ?>">
<label>Immatriculation<input name="immatriculation" required maxlength="30" value="<?= h($edit['immatriculation'] ?? '') ?>"></label>
<label>Marque<input name="marque" required maxlength="100" value="<?= h($edit['marque'] ?? '') ?>"></label>
<label>Modèle<input name="modele" required maxlength="100" value="<?= h($edit['modele'] ?? '') ?>"></label>
<label>Nombre de places<input type="number" min="1" name="nombre_places" required value="<?= h($edit['nombre_places'] ?? '4') ?>"></label>
<?php if ($editHasActiveAssignment): ?>
<label>Statut du véhicule<input value="Affecté (géré automatiquement)" readonly><input type="hidden" name="statut" value="affecte"></label>
<?php else: ?>
<label>Statut<select name="statut"><?php foreach(['disponible','maintenance','hors_service'] as $s): ?><option value="<?= h($s) ?>" <?= (($edit['statut'] ?? 'disponible')===$s?'selected':'') ?>><?= h($s) ?></option><?php endforeach ?></select></label>
<?php endif ?><button>Enregistrer</button></form></section>
<section class="panel"><h2>Parc automobile</h2><table><thead><tr><th>Immatriculation</th><th>Marque / modèle</th><th>Places</th><th>Statut</th><th>Affectation</th><th>Action</th></tr></thead><tbody>
<?php foreach($rows as $v): ?><tr><td><?= h($v['immatriculation']) ?></td><td><?= h($v['marque'].' '.$v['modele']) ?></td><td><?= h($v['nombre_places']) ?></td><td><?= h($v['statut']) ?></td><td><?= !empty($v['affectation_active'])?'Active':'Aucune' ?></td><td><a href="?edit=<?= h($v['id_vehicule']) ?>">Modifier</a></td></tr><?php endforeach ?>
<?php if(!$rows): ?><tr><td colspan="6">Aucun véhicule enregistré.</td></tr><?php endif ?></tbody></table></section>
<?php admin_layout_end(); ?>