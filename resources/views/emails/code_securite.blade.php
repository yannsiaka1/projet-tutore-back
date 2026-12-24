<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Code de Sécurité</title>
</head>
<body>
    <h2>Bonjour {{ $prenom }} {{ $nom }},</h2>

    <p>Votre compte vient d'être créé.</p>

    <p>Voici votre code de sécurité :</p>

    <h1 style="color: #2c3e50;">{{ $code }}</h1>

    <p>Conservez-le : il est demandé à chaque connexion, avec votre mot de passe. Ne le partagez avec personne.</p>

    <p>Cordialement,<br>
    L'équipe de la plateforme</p>
</body>
</html>
