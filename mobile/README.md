# Yorilife Team

Employee app (React Native + Expo, dark mode, English / Gujarati / Hindi). Phase 2 submits Sec. Qty and Closing Stock, shows Pending / Submitted / Approved / Rejected, and gives a manager a read-only Team tab. Approval is done in the ERP under App Administration.

It talks only to the existing PHP API at `/api/mobile/v1`. The bearer token (`ylt_…`) is stored in Expo SecureStore on iOS and Android, and in the browser's local storage on Expo web.

## Run on this PC

From `mobile/`:

```
npm start
```

Then press `w` for Expo web, or run `npm run web`. Web requests to `/api` are proxied to `http://127.0.0.1:8000`, so the PHP API must already be running (Laragon or `php -S`).

## Try it on a phone (Expo Go)

1. Install **Expo Go** from the Play Store or App Store.
2. Make sure the phone and this PC are on the same Wi-Fi.
3. Start the API so the phone can reach it (`php -S 0.0.0.0:8000 -t public`, or Laragon Apache listening on the LAN). `localhost` on the phone is the phone itself, not this PC.
4. In `mobile/`, set the public API origin to this PC's LAN address, then start Expo:

```
# PowerShell example
$env:EXPO_PUBLIC_API_URL="http://192.168.x.x:8000"
npm start
```

5. Scan the QR code with Expo Go (Android) or the Camera app (iOS).

If the host URI already shows this PC's LAN IP, the app will also try `http://<that-ip>:8000` when `EXPO_PUBLIC_API_URL` is not set.

## Installable test build (EAS)

A store-ready or installable APK/IPA is not created from this folder alone. You will need to:

1. Create or log in to an Expo account (`npx eas-cli login`) — this has to be done by you.
2. From `mobile/`, run `npx eas-cli build --profile preview --platform android` for an APK you can install, and the same with `--platform ios` for a cloud iOS build (no Mac required).
3. Production store builds also need the company Apple Developer and Google Play accounts, plus a public HTTPS API.

Do not put API secrets in the app. Only the public API URL, and optionally the public Expo project id, are needed.

## Notifications and push

The Home bell and the Home tab badge open the notification list. Tap a row to open the entry, the announcement, or Profile, and to mark it read. Profile → Push notifications can mute a category. The list still records it.

Push registration runs after sign-in and is removed on sign-out of this device. It does nothing until `EXPO_PUBLIC_EAS_PROJECT_ID` is set (see `.env.example`). The API sends a push only when `EXPO_PUSH_ENABLED=true`. FCM and APNs keys are configured in the Expo project, not in this repo. Android Expo Go cannot receive remote pushes on this SDK; iOS Expo Go can, and an Android development build can, without a store account. The in-app list works either way.

## Phone test of the submit and approval loop (Expo Go)

Use the **test** database only. Passwords live in `backend/tests/e2e-seed-mobile.php` (the constants named in that file). Do not copy them into chat. The employee login id is `ye26.mobile@example.test`. The manager login id is `ye26.manager@example.test`. The employee is asked to set a new password on first sign-in; after that, the "after the forced password change" constant in the seed file is the one that works. The manager account is not forced to change.

1. Start MySQL. From `backend/`, seed with `TEST_DB_DATABASE=yorilife_erp_test` and `php tests/e2e-seed-mobile.php`.
2. Start the API on the LAN with `APP_ENV=testing` and `DB_DATABASE=yorilife_erp_test`, so `X-Test-Today` is honoured. Production ignores that header.
3. From `mobile/`, set `EXPO_PUBLIC_API_URL` to `http://<this-PC>:8002` (the test API), and `EXPO_PUBLIC_TEST_TODAY` to the date that opens the window you want:
   - `2026-11-03` — October is open for the employee (days 1–5).
   - `2026-11-08` — manager approval window (days 6–10).
   - `2026-11-16` — October is locked for everyone.
4. `npx expo start --lan --port 8081`. The phone and the PC must be on the same Wi-Fi. Open the `exp://` link in Expo Go.
5. As the employee, open Entry, edit one product, enter Sec. Qty and Closing Stock, Save, then Submit. The badge becomes Submitted. Submitting the same numbers again does not create a second submission.
6. In the ERP (signed in as an admin, with the same test API and the same test date in the approval window), open **App Administration → App Approvals**, open that employee, and Approve. Extra Qty on the Bonus Calc line is left as the office entered it.
7. Pull to refresh in the app. The badge becomes Approved and the manager's comment, if any, is read-only.
8. As the manager in the app (Team tab), open the employee. The quantities cannot be edited. A comment notifies the employee.
9. Profile → Devices signs out one phone and leaves the other signed in. Sign out on this device revokes this phone's token and its push registration.
10. Open the bell on Home. The list is in the language chosen in Profile. Pull to refresh. Mark all read clears the badge. With no Expo project id, the list still fills and no push token is registered.
