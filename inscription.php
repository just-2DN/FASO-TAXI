<?php
require "config/database.php";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
  $mdp = password_hash($_POST["mot_de_passe"], PASSWORD_DEFAULT);
  $sql = "INSERT INTO utilisateur (nom, prenom, tel, email, mot_de_passe)
          VALUES (?, ?, ?, ?, ?)";
  try {
    $req = $pdo->prepare($sql);
    $req->execute([$_POST["nom"], $_POST["prenom"], $_POST["tel"], $_POST["email"] ?: null, $mdp]);
    header("Location: connexion.php");
    exit;
  } catch (PDOException $e) {
    if ($e->getCode() != 23000) throw $e;
    $message = "Ce numéro ou e-mail est déjà utilisé";
  }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inscription</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body>
    <header class="entete">
        <h1>Inscription</h1>
        <nav class="menu"><a href="connexion.php">Se connecter</a></nav>
    </header>
    <main class="conteneur">
        <?php if (!empty($message)): ?>
            <p class="message"><?= $message ?></p>
        <?php endif; ?>
        <form name="form_inscription" class="formulaire carte" method="post">
            <div class="champ">
                <label for="nom">Nom</label>
                <input type="text" id="nom" name="nom" required>
            </div>
            <div class="champ">
                <label for="prenom">Prénom</label>
                <input type="text" id="prenom" name="prenom" required>
            </div>
            <div class="champ">
                <label for="tel">Téléphone</label>
                <input type="tel" id="tel" name="tel" required>
            </div>
            <div class="champ">
                <label for="email">E-mail (facultatif)</label>
                <input type="email" id="email" name="email">
            </div>
            <div class="champ">
                <label for="mot_de_passe">Mot de passe</label>
                <input type="password" id="mot_de_passe" name="mot_de_passe" required>
            </div>
            <button type="submit" class="bouton bouton-principal">S'inscrire</button>
        </form>
    </main>
</body>
</html>
