# Guide for mobile apps

How a mobile app registers for push notifications and handles them.

## Basics

- Base address: `https://<nextcloud>/ocs/v2.php/apps/firebase_push/api/v1`
- Login: HTTP Basic with the login name and the **app password** from the [login flow](https://docs.nextcloud.com/server/latest/developer_manual/client_apis/LoginFlow/index.html). An existing Nextcloud session works too.
- Send these headers with every request:

  ```
  OCS-APIRequest: true
  Accept: application/json
  Content-Type: application/json
  ```

- Answers have the usual OCS form. The content is in `ocs.data`, the HTTP status shows the result. Errors have a text in `ocs.data.error`.
- The account always comes from the login. A user name in the request is ignored.

| Request | Purpose |
|---|---|
| `GET /status` | Is push available? |
| `GET /devices` | Own devices |
| `PUT /devices/{installationId}` | Register or update a device |
| `DELETE /devices/{installationId}` | Remove a device |
| `POST /devices/{installationId}/test` | Send a test notification |

## Check availability

`GET /status`, or `ocs.data.capabilities.firebase_push` in `/ocs/v2.php/cloud/capabilities`:

```json
{
  "available": true,
  "api-versions": ["v1"],
  "features": ["talk-messages", "talk-mentions", "talk-calls", "dismiss", "test"],
  "platforms": ["android", "ios"],
  "includes-text": false,
  "talk-only": false
}
```

A `404` or a missing entry means that the app is not installed. With `available: false` Firebase is not set up yet. You can register anyway, pushes then start as soon as it is.

## Register after login

Create a random UUID once per installation and keep it. Use the same one for all accounts. Then send after every successful login **and on every start of the app**:

`PUT /devices/8f14e45f-ceea-467f-a8d1-3b2c1d4e5f60`

```json
{
  "token": "<Firebase registration token>",
  "platform": "android",
  "name": "Pixel 9"
}
```

`platform` is `android` or `ios`. `name` is optional, up to 64 characters, and is shown in the personal settings.

```json
{
  "installationId": "8f14e45f-ceea-467f-a8d1-3b2c1d4e5f60",
  "registrationId": "vDMqj3XGt9OE578ZzcmU8spnSvTChaIb",
  "platform": "android",
  "name": "Pixel 9",
  "createdAt": 1798451698,
  "updatedAt": 1798451698
}
```

**Store `registrationId` with the account.** Every push contains it. It stays the same when you register again.

| Status | Meaning |
|---|---|
| 200 | Registered or updated |
| 400 | Invalid UUID, token or platform |
| 401 | Login is no longer valid |
| 429 | More than 60 registrations in one hour |

**A failed registration must never stop the login.** Start it in the background after the login is complete, ignore errors in the interface and try again later, for example with WorkManager and on the next start.

```kotlin
suspend fun onLoginCompleted(account: Account) {
    openHome(account)
    appScope.launch {
        runCatching {
            val token = FirebaseMessaging.getInstance().token.await()
            val device = api.registerDevice(account, installationId, token, "android", Build.MODEL)
            accounts.saveRegistrationId(account, device.registrationId)
        }.onFailure { scheduleRegistrationRetry(account) }
    }
}
```

## New token

Firebase replaces tokens from time to time. Send the same `PUT` again with the new token, from `onNewToken` on Android and `messaging(_:didReceiveRegistrationToken:)` on iOS. The device is updated and not created twice.

If Firebase reports a token as unregistered, the server removes the device. Registering on every start brings it back.

## Logout and switching accounts

1. `DELETE /devices/{installationId}` while the app password is still valid. This also answers `200` if the device is already gone.
2. Delete the app password with `DELETE /ocs/v2.php/core/apppassword`. This removes the device as well, in case step 1 failed.
3. Forget the stored `registrationId`.

A Firebase token belongs to one account of a Nextcloud. If another account registers with the same token, the previous one loses it. After switching accounts, register the active account again. Different Nextcloud servers do not affect each other.

A user can have 20 devices. With more, the one that has not registered for the longest time is removed.

If no app password is used but a browser session, the registration ends with the logout of this session.

## Content of a push

All data is in `data`, and every value is a string. Ignore unknown fields and unknown values of `type` and `kind`.

| Field | Content |
|---|---|
| `version` | `1` |
| `registration_id` | Which account this is for. **Ignore the push if you do not know the ID.** |
| `type` | `notification`, `dismiss` or `test` |
| `kind` | Only for `notification`: `message`, `mention`, `reply`, `reaction`, `call` or `other` |
| `app` | App that created it, `spreed` for Talk |
| `object_type`, `object_id` | What it is about. For Talk: `chat` or `call`, and the token of the conversation |
| `timestamp` | Time of the notification in seconds |
| `message_id`, `thread_id` | Only for Talk messages, if known |
| `text` | Only if the administration allows it: text of the notification, up to 500 characters |

```json
{
  "version": "1",
  "registration_id": "vDMqj3XGt9OE578ZzcmU8spnSvTChaIb",
  "type": "notification",
  "kind": "message",
  "app": "spreed",
  "object_type": "chat",
  "object_id": "9uxwskrc",
  "timestamp": "1798451699",
  "message_id": "2"
}
```

`message_id` and `thread_id` come from internal data of Talk and may be missing in future versions. The app must work without them.

### Load the content

Without `text`, load the content with the login of the account:

- Any notification: `GET /ocs/v2.php/apps/notifications/api/v2/notifications`, then find the entry with the same `app`, `object_type` and `object_id`. Talk adds the message there, so its `object_id` is `9uxwskrc/2`: compare only the part before the `/`
- Talk: the [chat API](https://nextcloud-talk.readthedocs.io/en/latest/chat/) with the token of the conversation

If this fails, show a general text such as "New message".

### Buttons

The notifications API also returns the buttons of a notification in `actions`, for example to approve a login:

| Field | Meaning |
|---|---|
| `label` | Text of the button in the language of the account |
| `link` | Address to call |
| `type` | `GET`, `POST`, `PUT` or `DELETE`: call the address with the login of the account and the header `OCS-APIRequest: true`. `WEB`: open it in the browser |
| `primary` | `true` for the main button |

- Two buttons can have the same `link` and differ only in `type`.
- Send the login only to the server of the account, and only over HTTPS.
- Load the notification again when a button is pressed, and only call what is still offered.
- Require an unlocked phone. Otherwise anyone holding it could approve a login.

### Android

Pushes contain data only, so `onMessageReceived` is always called and the app shows the notification itself. Talk notifications and those that Nextcloud marks as important, such as login requests, have a high priority. Android lowers the priority of apps that get such pushes and then show nothing.

### iOS

Pushes contain a general text in the language of the user, for example "New message". They have `mutable-content`, so a Notification Service Extension can load the content and replace the text.

`dismiss` is a silent background push. iOS delays or drops these, so also remove outdated notifications when the app opens.

### Remove notifications

`dismiss` means that something was read, answered or deleted. Remove all shown notifications with the same `registration_id`, `app`, `object_type` and `object_id` whose `timestamp` is **not later** than the one in the push.

If someone removes a single notification in Nextcloud, this can also remove older ones about the same object.

## Incoming calls

What Talk does, checked in its source code and with Nextcloud 32 and 35:

| Event | Push |
|---|---|
| A call starts, or somebody is rung again | `kind: call`, valid for 45 seconds |
| The user joins the call on any device | `dismiss` with `object_type: call` |
| The caller hangs up, or the call ends | **No push of the type `call` or `dismiss`** |
| The user declines | Nothing, Talk has no such event |

So the mobile app has to do this while it rings:

1. Ignore the push if `timestamp` is older than 45 seconds.
2. Ask `GET /ocs/v2.php/apps/spreed/api/v4/call/{token}` every few seconds. Stop ringing when the list is empty.
3. Stop ringing after 45 seconds at the latest.

Calls that were started silently, muted calls and conversations with calls switched off create no notification in Talk and so no push.

On Android, show the call with a full screen intent and `CallStyle`. On iOS, CallKit needs VoIP pushes, which Firebase cannot send. A call therefore appears as a normal notification.

## Test

`POST /devices/{installationId}/test` sends a push with `type: test`.

| Status | Meaning |
|---|---|
| 200 | Firebase accepted it |
| 404 | Not registered for this account |
| 410 | Firebase no longer knows the token, the device was removed. Get a new token and register again. |
| 412 | Firebase is not set up in Nextcloud |
| 429 | More than 10 tests in 10 minutes |
| 502 | Firebase cannot be reached or refused the message |
