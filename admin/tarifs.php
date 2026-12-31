<?php
require_once __DIR__ . '/_bootstrap.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
 admin_verify_csrf();
 try {
  $action=$_POST['action']??'';
  if($action==='create'){$tariffService->create($_POST);admin_flash('Tarif ajouté.');}
  elseif($action==='update'){$id=filter_var($_POST['id_tarif']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if($id===false)throw new InvalidArgumentException('Identifiant de tarif invalide.');$tariffService->update($id,$_POST);admin_flash('Tarif modifié.');}
  elseif($action==='activate'){$id=filter_var($_POST['id_tarif']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if($id===false)throw new InvalidArgumentException('Identifiant de tarif invalide.');$tariffService->activate($id);admin_flash('Tarif activé.');}
  elseif($action==='deactivate'){$id=filter_var($_POST['id_tarif']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if($id===false)throw new InvalidArgumentException('Identifiant de tarif invalide.');$tariffService->deactivate($id);admin_flash('Tarif désactivé.');}
  else{throw new InvalidArgumentException('Action inconnue.');}
 } catch(Throwable $e){admin_flash_exception($e, 'Impossible d’enregistrer le tarif.');}
 header('Location: tarifs.php');exit;
}
$repo=new TariffRepository($pdo);$rows=$tariffService->findAll();$edit=isset($_GET['edit'])?$repo->findById((int)$_GET['edit']):null;
admin_layout_start('Gestion des tarifs');
?>
<section class="panel"><h2><?= $edit?'Modifier le tarif':'Ajouter un tarif' ?></h2><form method="post" class="form-grid"><input type="hidden" name="csrf_token" value="<?= h(admin_csrf_token()) ?>"><input type="hidden" name="action" value="<?= $edit?'update':'create' ?>"><input type="hidden" name="id_tarif" value="<?= h($edit['id_tarif']??'') ?>">
<label>Service<select name="type_service"><option value="taxi" <?= (($edit['type_service']??'')==='taxi'?'selected':'') ?>>Taxi</option><option value="colis" <?= (($edit['type_service']??'')==='colis'?'selected':'') ?>>Colis</option></select></label>
<label>Prix de base (F)<input name="prix_base" type="number" min="0" step="1" required value="<?= h($edit['prix_base']??'') ?>"></label>
<label>Prix par km (F)<input name="prix_par_km" type="number" min="0" step="1" value="<?= h($edit['prix_par_km']??'') ?>"></label>
<label>Date de début<input type="date" name="date_debut" required value="<?= h($edit['date_debut']??date('Y-m-d')) ?>"></label>
<label>Date de fin<input type="date" name="date_fin" value="<?= h($edit['date_fin']??'') ?>"></label>
<label>Statut<select name="statut"><option value="actif" <?= (($edit['statut'] ?? 'actif') === 'actif' ? 'selected' : '') ?>>Actif</option><option value="inactif" <?= (($edit['statut'] ?? '') === 'inactif' ? 'selected' : '') ?>>Inactif</option></select></label>
<label>Description<input name="description" maxlength="500" value="<?= h($edit['description']??'') ?>"></label><button>Enregistrer</button></form></section>
<section class="panel"><h2>Tarifs enregistrés</h2><table><thead><tr><th>Service</th><th>Base</th><th>Par km</th><th>Période</th><th>Statut</th><th>Actions</th></tr></thead><tbody>
<?php foreach($rows as $t): ?><tr><td><?= h($t['type_service']) ?></td><td><?= h($t['prix_base']) ?> F</td><td><?= h($t['prix_par_km']??'—') ?></td><td><?= h($t['date_debut'].' → '.($t['date_fin']??'sans fin')) ?></td><td><?= h($t['statut']) ?></td><td><a href="?edit=<?= h($t['id_tarif']) ?>">Modifier</a> <form method="post" style="display:inline"><input type="hidden" name="csrf_token" value="<?= h(admin_csrf_token()) ?>"><input type="hidden" name="id_tarif" value="<?= h($t['id_tarif']) ?>"><input type="hidden" name="action" value="<?= $t['statut']==='actif'?'deactivate':'activate' ?>"><button><?= $t['statut']==='actif'?'Désactiver':'Activer' ?></button></form></td></tr><?php endforeach ?>
<?php if(!$rows): ?><tr><td colspan="6">Aucun tarif.</td></tr><?php endif ?></tbody></table></section>
<?php admin_layout_end(); ?>