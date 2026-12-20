# Installation Windows de KC_SMA

`dist/KC_SMA Setup 1.0.0.exe` installe un raccourci qui ouvre l'application Chrome KC_SMA dans sa fenetre dediee, comme la commande `chrome_proxy.exe --profile-directory="Profile 2" --app-id=echadlfleoodggelnbjmjkcoaapopijl`. Il ne s'ouvre pas dans un onglet de navigateur normal. Le nom KC_SMA est utilise dans le programme, le Setup, les raccourcis et la liste des programmes Windows. L'icone KC fournie dans `packaging/windows/kc.ico` est integree a l'application, au programme d'installation et aux raccourcis du Bureau et du menu Demarrer.

Google Chrome doit etre installe et le profil local `Profile 2` doit deja contenir l'application correspondant a l'identifiant `echadlfleoodggelnbjmjkcoaapopijl`. Le raccourci utilise le chemin standard `C:\Program Files\Google\Chrome\Application\chrome_proxy.exe`, avec recherche des autres emplacements habituels de Chrome. Si le profil manque, le programme demande d'ouvrir Chrome avec le bon profil et d'installer l'application.

L'application PHP et sa base de donnees doivent toujours etre hebergees sur le serveur. Le Setup installe uniquement le lanceur Windows et ne demande pas les identifiants du serveur.

La desinstallation est disponible dans les parametres Windows ou dans le menu Demarrer.

## Regenerer les fichiers EXE

Depuis la racine du depot, sur Windows avec le compilateur .NET Framework :

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\packaging\windows\build.ps1
```

Le programme d'installation est genere dans `dist/KC_SMA Setup 1.0.0.exe`. Il contient le petit lanceur Chrome et son icone. La compilation utilise le compilateur C# du .NET Framework.

## Application sans Chrome

Pour compiler `dist/kc_sma.exe`, qui affiche le site KC_SMA dans sa propre fenetre sans lancer Chrome :

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\packaging\windows\build-webview2.ps1
```

Le programme utilise le runtime Microsoft Edge WebView2, et non Google Chrome. Ce runtime doit etre installe sur le PC. Le fichier EXE integre les bibliotheques WebView2 et fonctionne avec le runtime WebView2 deja installe ; il n'embarque pas le serveur PHP ni la base de donnees. Une connexion Internet et un site fonctionnel a `https://ahdd.ahdd.net` sont necessaires. Le composant natif WebView2 est extrait automatiquement dans le profil Windows de l'utilisateur au premier lancement.
