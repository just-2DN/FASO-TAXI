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
    try {
      $req->execute([$_POST["id"]]);
    } catch (PDOException $e) {
      if ($e->getCode() != 23000) throw $e;
      $message = "Impossible : ce compte a des commandes enregistrées.";
    }
  } else {
    $req = $pdo->prepare("UPDATE utilisateur SET role = ? WHERE id_utilisateur = ?");
    $req->execute([$_POST["role"], $_POST["id"]]);
  }
}
$users = $pdo->query("SELECT * FROM utilisateur")->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Liste des utilisateurs</title>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>
    <header class="entete">
        <h1>Liste des utilisateurs</h1>
        <nav class="menu"><a href="../profil.php">Mon profil</a><a href="../deconnexion.php">Se déconnecter</a></nav>
    </header>
    <main class="conteneur">
        <?php if (!empty($message)) { ?><p class="message"><?= $message ?></p><?php } ?>
        <table class="tableau">
            <thead>
                <tr><th>Nom</th><th>Téléphone</th><th>Rôle</th><th>Actions</th></tr>
            </thead>
            <tbody>
                <?php foreach ($users as $u) { ?>
                    <tr>
                        <td><?= htmlspecialchars($u["nom"] . " " . $u["prenom"]) ?></td>
                        <td><?= htmlspecialchars($u["tel"]) ?></td>
                        <td><?= htmlspecialchars($u["role"]) ?></td>
                        <td>
                            <form class="formulaire-action" method="post">
                                <input type="hidden" name="id" value="<?= $u["id_utilisateur"] ?>">
                                <input type="hidden" name="jeton" value="<?= $_SESSION["jeton"] ?>">
                                <select name="role">
                                    <?php foreach (["client", "chauffeur", "livreur", "admin"] as $role) { ?>
                                        <option <?= $u["role"] === $role ? "selected" : "" ?>><?= $role ?></option>
                                    <?php } ?>
                                </select>
                                <button class="bouton bouton-principal" name="action" value="changer">Changer le rôle</button>
                                <button class="bouton bouton-secondaire" name="action" value="supprimer">Supprimer</button>
                            </form>
                        </td>
                    </tr>
                <?php } ?>
            </tbody>
        </table>
    </main>
</body>
</html>
