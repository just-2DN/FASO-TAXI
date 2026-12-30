<?php
session_start();
require "../config/database.php";

if (($_SESSION["role"] ?? "") !== "admin") {
  header("Location: ../connexion.php");
  exit;
}
$_SESSION["jeton"] ??= bin2hex(random_bytes(16));

if ($_SERVER["REQUEST_METHOD"] === "POST" && $_POST["jeton"] === $_SESSION["jeton"]
    && $_POST["id"] != $_SESSION["id"]) {
  if ($_POST["action"] === "supprimer") {
    $req = $pdo->prepare("DELETE FROM utilisateur WHERE id_utilisateur = ?");
    $req->execute([$_POST["id"]]);
  } else {
    $req = $pdo->prepare("UPDATE utilisateur SET role = ? WHERE id_utilisateur = ?");
    $req->execute([$_POST["role"], $_POST["id"]]);
  }
}
$users = $pdo->query("SELECT * FROM utilisateur")->fetchAll();
?>
<meta charset="utf-8">
<style>
  body { font-family: Arial; background: #f1f1f1; color: #111; max-width: 800px; margin: 30px auto; padding: 0 15px; }
  form { background: white; padding: 12px; margin-bottom: 10px; border-radius: 6px; }
  select { padding: 6px; margin: 0 5px; }
  button { padding: 7px 12px; margin: 3px; background: #333333; color: white; border: none; border-radius: 5px; }
  button[value="supprimer"] { background: #c62828; }
</style>
<h1>Liste des utilisateurs</h1>

<?php foreach ($users as $u) { ?>
  <form method="post">
    <?= htmlspecialchars($u["nom"] . " " . $u["prenom"] . " - " . $u["tel"] . " - " . $u["role"]) ?>
    <input type="hidden" name="id" value="<?= $u["id_utilisateur"] ?>">
    <input type="hidden" name="jeton" value="<?= $_SESSION["jeton"] ?>">
    <select name="role">
  <?php foreach (["client", "chauffeur", "livreur", "admin"] as $r) { ?>
    <option <?= $u["role"] === $r ? "selected" : "" ?>><?= $r ?></option>
  <?php } ?>
    </select>
    <button name="action" value="changer">Changer le rôle</button>
    <button name="action" value="supprimer">Supprimer</button>
  </form>
<?php } ?>
<a href="../deconnexion.php">Se déconnecter</a>
