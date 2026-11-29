# Yorilife Team

Phase 1 of the employee app (React Native + Expo, dark mode, English / Gujarati / Hindi).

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

Do not put API secrets in the app. Only the public API URL is needed.
