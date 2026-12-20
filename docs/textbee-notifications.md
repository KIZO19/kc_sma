# Notifications SMS avec TextBee

KC_SMA peut envoyer automatiquement un SMS au parent après l'enregistrement d'un paiement et après la validation d'une inscription. Les messages internes de l'application restent également actifs.

## Configuration

1. Connectez un téléphone Android à votre compte TextBee et laissez l'application TextBee active.
2. Créez une clé API dans le tableau de bord TextBee.
3. Copiez `.env.example` vers `.env.local`, puis définissez :

```dotenv
PAYMENT_PROVIDER=textbee
PAYMENT_CHANNEL=sms
PAYMENT_TEXTBEE_API_KEY=votre-cle-api
PAYMENT_TEXTBEE_DEVICE_ID=
```

`PAYMENT_TEXTBEE_DEVICE_ID` est facultatif si votre compte a déjà un appareil par défaut. L'URL par défaut est `https://api.textbee.dev/api/v1/gateway/send-sms`.

4. Vérifiez que le canal SMS est autorisé pour l'école dans les paramètres de notifications.
5. Renseignez un numéro de téléphone valide pour chaque parent. Les numéros locaux commençant par `0` sont convertis en format international RDC (`+243`); les numéros d'autres pays doivent déjà inclure leur indicatif international.

TextBee accepte le SMS dans sa file d'attente, mais cette acceptation ne confirme pas sa livraison. Le téléphone Android doit être connecté et disposer d'une SIM permettant l'envoi de SMS. L'envoi n'est pas activé tant que la clé API n'est pas renseignée.

Documentation officielle : [envoi de SMS avec l'API TextBee](https://textbee.dev/docs/sending-sms/sending-sms).
