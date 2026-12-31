<?php
session_start();
require "config/database.php";
require_once "includes/security.php";
if (!isset($_SESSION["id"])) {
  header("Location: connexion.php");
  exit;
}
if ($_SERVER["REQUEST_METHOD"] === "POST") {
  app_verify_csrf();
  $nom = $_POST["nom"] ?? null;
  $prenom = $_POST["prenom"] ?? null;
  $tel = $_POST["tel"] ?? null;
  $email = $_POST["email"] ?? '';
  if (
    !is_string($nom) || trim($nom) === '' || mb_strlen(trim($nom), 'UTF-8') > 50
    || !is_string($prenom) || trim($prenom) === '' || mb_strlen(trim($prenom), 'UTF-8') > 80
    || !is_string($tel) || !preg_match('/^[0-9+ ]{8,20}$/D', trim($tel))
    || !is_string($email) || ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100))
  ) {
    $message = "Vérifiez les informations du profil.";
  } else {
  $req = $pdo->prepare("UPDATE utilisateur SET nom = ?, prenom = ?, tel = ?, email = ? WHERE id_utilisateur = ?");
  try {
    $req->execute([trim($nom), trim($prenom), trim($tel), $email === '' ? null : trim($email), $_SESSION["id"]]);
    $message = "Profil mis à jour";
  } catch (PDOException $e) {
    if ($e->getCode() != 23000) throw $e;
    $message = "Ce numéro ou e-mail est déjà utilisé";
  }
  }
}
$req = $pdo->prepare("SELECT * FROM utilisateur WHERE id_utilisateur = ?");
$req->execute([$_SESSION["id"]]);
$u = $req->fetch();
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
            <?php if ($u["role"] === "client"): ?><a href="client/reserver_taxi.php">Réserver un taxi</a><?php endif; ?>
            <?php if ($u["role"] === "chauffeur"): ?><a href="chauffeur/demandes.php">Demandes</a><?php endif; ?>
            <?php if ($u["role"] === "client"): ?><a href="client/envoyer_colis.php">Envoyer un colis</a><?php endif; ?>
            <?php if ($u["role"] === "livreur"): ?><a href="livreur/demandes.php">Livraisons</a><?php endif; ?>
            <?php if ($u["role"] === "client"): ?><a href="client/mes_reservations.php">Mes réservations</a><a href="client/mes_colis.php">Mes colis</a><?php endif; ?>
            <?php if ($u["role"] === "client"): ?><a href="client/paiement.php">Paiements</a><?php endif; ?>
            <?php if ($u["role"] === "admin"): ?><a href="admin/utilisateurs.php">Utilisateurs</a><?php endif; ?>
            <form method="post" action="deconnexion.php">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(app_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                <button type="submit" class="bouton bouton-secondaire">Se déconnecter</button>
            </form>
        </nav>
    </header>
    <main class="conteneur">
        <?php if (!empty($message)): ?>
            <p class="message"><?= htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
        <?php endif; ?>
        <form name="form_profil" class="formulaire carte" method="post">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(app_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
            <div class="champ">
                <label for="nom">Nom</label>
                <input type="text" id="nom" name="nom" value="<?= htmlspecialchars($u["nom"] ?? "") ?>" required>
            </div>
            <div class="champ">
                <label for="prenom">Prénom</label>
                <input type="text" id="prenom" name="prenom" value="<?= htmlspecialchars($u["prenom"] ?? "") ?>" required>
            </div>
            <div class="champ">
                <label for="tel">Téléphone</label>
                <input type="tel" id="tel" name="tel" value="<?= htmlspecialchars($u["tel"] ?? "") ?>" required>
            </div>
            <div class="champ">
                <label for="email">E-mail</label>
                <input type="email" id="email" name="email" value="<?= htmlspecialchars($u["email"] ?? "") ?>">
            </div>
            <button type="submit" class="bouton bouton-principal">Modifier</button>
        </form>
    </main>
</body>
</html>
