# Firebase Push Bridge

A Nextcloud app that forwards notifications to **your own mobile app** through **your own Firebase Cloud Messaging project**. Made for Talk: messages, mentions and incoming calls.

It runs inside Nextcloud and needs no push proxy and no extra database. The official Nextcloud apps keep their own push notifications.

[Changelog](CHANGELOG.md) · [Guide for mobile apps](MOBILE_INTEGRATION.md) · [Report a problem](https://github.com/ollimaz/firebase_push/issues)

> The app is not in the Nextcloud App Store yet. It is not affiliated with Google or Nextcloud GmbH.

## What you need

- Nextcloud 32 to 36 with the app "Notifications", which is part of Nextcloud. Talk is optional.
- A Firebase project
- A mobile app that uses this project and follows the [guide for mobile apps](MOBILE_INTEGRATION.md). The official Nextcloud apps cannot receive these messages.
- The server must reach `oauth2.googleapis.com` and `fcm.googleapis.com` over HTTPS.

## Installation

1. Install the app from source:

   ```bash
   cd /path/to/nextcloud/apps
   git clone https://github.com/ollimaz/firebase_push.git
   occ app:enable firebase_push
   ```

2. In the [Google Cloud console](https://console.cloud.google.com/), check that the "Firebase Cloud Messaging API" is enabled for your project.
3. In the [Firebase console](https://console.firebase.google.com/), open "Project settings", "Service accounts" and create a new private key. A service account that may only send messages (role "Firebase Cloud Messaging API Admin") is safer than the default account.
4. In Nextcloud, open "Administration settings", "Mobile push" and choose the downloaded file. The connection is tested right away.
5. Delete the downloaded file.

For iOS, also upload your APNs key in the Firebase console under "Cloud Messaging".

## How it works

- Nextcloud hands every notification to this app through the public interface `OCP\Notification\IApp`. The app that created the notification has already decided who gets one, so muted Talk conversations stay muted.
- Nothing is sent to people with the status "Do not disturb", except for conversations they marked as important. This is the same rule as for the official apps.
- Removed notifications are forwarded too. If somebody answers a call on one device, the others can stop ringing.
- Each notification is sent once, within the request that caused it. There is no retry. If Firebase does not answer, the request waits 4 seconds at most, and then nothing is sent for one minute. Talk itself keeps working, and every notification stays visible in Nextcloud.

## Data protection and security

- By default Firebase gets the token of the device, a random registration ID, the app and type of the notification, the ID of the object (for Talk the token of the conversation), the number of the message and the time. It gets no user names and no texts.
- If you switch on "Include the notification text", names and message previews pass through Google and, for iOS, Apple.
- The private key and the device tokens are stored encrypted with the secret of your Nextcloud. No interface returns them.
- A device belongs to the account that is logged in. Revoking the app password in Nextcloud, logging out or deleting the account ends its notifications.
- Only the fixed addresses of Google are contacted. Addresses in the key file are ignored.

## Known limits

- **Hanging up:** Talk creates no notification when a call ends or the caller hangs up. The mobile app has to check the call itself while it rings, see the [guide](MOBILE_INTEGRATION.md#incoming-calls).
- **iOS calls:** Firebase cannot send the VoIP pushes that Apple requires for the full call screen (CallKit). Calls arrive as a normal notification.
- **Two accounts of the same Nextcloud on one phone:** only the account that registered last gets notifications, because Firebase knows only one token per app installation.
- **Remote wipe:** a device that is marked for wiping still gets references until it has been wiped. Remove it in the personal settings to stop them at once.
- **Large conversations:** sending stops after about 5 seconds, so with several hundred devices some may get nothing.
- **Tested with:** Nextcloud 32 and 35 with Talk, against a simulated Firebase server. A test with real Firebase, real phones and federated conversations is still open.

## Development

```bash
composer update
vendor/bin/phpunit -c tests/phpunit.xml
```

Source strings are English. Only `l10n/de.json` is edited by hand, the other files come from the [`l10n-tools`](https://github.com/ollimaz/leiterrunde/tree/main/l10n-tools) of the Leiterrunde app.

A release starts with a tag like `v1.2.3` on `main`. The workflow tests the app, scans it, waits for an approval, then signs it and publishes it on GitHub and in the App Store. It needs:

- `.github/app-store.crt`: the certificate of the app
- environment `app-store`: secrets `APP_PRIVATE_KEY` and `APPSTORE_TOKEN`
- environment `rafter`: secret `RAFTER_API_KEY`

## License

[AGPL-3.0-or-later](LICENSE)
