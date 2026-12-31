<?php
require_once __DIR__ . '/_bootstrap.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    admin_verify_csrf();
    try {
        if (($_POST['action'] ?? '') === 'assign') {
            $vehicleId = filter_var($_POST['id_vehicule'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $driverId = filter_var($_POST['id_chauffeur'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($vehicleId === false || $driverId === false) {
                throw new InvalidArgumentException('Sélectionnez un véhicule et un chauffeur valides.');
            }
            $assignmentService->assign($vehicleId, $driverId);
            admin_flash('Affectation créée.');
        } elseif (($_POST['action'] ?? '') === 'finish') {
            $assignmentId = filter_var($_POST['id_affectation'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($assignmentId === false) {
                throw new InvalidArgumentException('Identifiant d’affectation invalide.');
            }
            $assignmentService->finish($assignmentId);
            admin_flash('Affectation terminée.');
        } else { throw new InvalidArgumentException('Action inconnue.'); }
    } catch (Throwable $e) { admin_flash_exception($e, 'Impossible de traiter cette affectation.'); }
    header('Location: affectations.php'); exit;
}
$vehicles=(new VehicleRepository($pdo))->findAll('', 'disponible');
$drivers=$pdo->query("SELECT ch.id_chauffeur,u.nom,u.prenom,ch.numero_permis,ch.date_validite_permis FROM chauffeurs ch JOIN utilisateurs u ON u.id_utilisateur=ch.id_utilisateur WHERE ch.statut_disponibilite='disponible' ORDER BY u.nom,u.prenom")->fetchAll();
$rows=$assignmentService->list();
admin_layout_start('Affectations véhicules / chauffeurs');
?>
<section class="panel"><h2>Nouvelle affectation</h2><form method="post" class="form-grid"><input type="hidden" name="csrf_token" value="<?= h(admin_csrf_token()) ?>"><input type="hidden" name="action" value="assign">
<label>Véhicule<select name="id_vehicule" required><option value="">Choisir</option><?php foreach($vehicles as $v): ?><option value="<?= h($v['id_vehicule']) ?>"><?= h($v['immatriculation'].' · '.$v['marque'].' '.$v['modele']) ?></option><?php endforeach ?></select></label>
<label>Chauffeur<select name="id_chauffeur" required><option value="">Choisir</option><?php foreach($drivers as $d): ?><option value="<?= h($d['id_chauffeur']) ?>"><?= h($d['nom'].' '.$d['prenom'].' · permis '.$d['numero_permis']) ?></option><?php endforeach ?></select></label><button>Créer l'affectation</button></form><p class="muted">Le service vérifie la disponibilité et la validité du permis avant l'affectation.</p></section>
<section class="panel"><h2>Historique des affectations</h2><table><thead><tr><th>Véhicule</th><th>Chauffeur</th><th>Début</th><th>Fin</th><th>Statut</th><th>Action</th></tr></thead><tbody>
<?php foreach($rows as $a): ?><tr><td><?= h($a['immatriculation']) ?></td><td><?= h(($a['chauffeur_nom']??'').' '.($a['chauffeur_prenom']??'')) ?></td><td><?= h($a['date_debut']) ?></td><td><?= h($a['date_fin']) ?></td><td><?= h($a['statut_affectation']??$a['statut']??'') ?></td><td><?php if(($a['statut_affectation']??$a['statut']??'')==='active'): ?><form method="post"><input type="hidden" name="csrf_token" value="<?= h(admin_csrf_token()) ?>"><input type="hidden" name="action" value="finish"><input type="hidden" name="id_affectation" value="<?= h($a['id_affectation']) ?>"><button class="danger">Terminer</button></form><?php endif ?></td></tr><?php endforeach ?>
<?php if(!$rows): ?><tr><td colspan="6">Aucune affectation.</td></tr><?php endif ?></tbody></table></section>
<?php admin_layout_end(); ?>