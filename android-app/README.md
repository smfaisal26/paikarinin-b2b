# পাইকারী নিন — Android app

Kotlin + Jetpack Compose app for Paikarinin.com. It talks to the live API at
`https://paikarinin.com/api/v1` (Sanctum bearer token), the same API the website exposes.

Screens: login, registration (optional reference mobile number), home/catalog with search and
categories, product detail with group/tier pricing and MOQ (prices hidden until the account can
see them), cart, COD checkout, orders with status/progress and Steadfast tracking, points & gift
claims, referral wallet (shows only the customer's own rate, with a full share link
`https://paikarinin.com/register?ref=01XXXXXXXXX`).

## Build

GitHub Actions (`.github/workflows/android.yml`) builds a signed APK on every push that touches
`android-app/` and publishes it as a GitHub release (`android-v1.0.<run>`).

Locally: put the Hind Siliguri TTFs in `app/src/main/res/font/` as `hind_regular.ttf`,
`hind_medium.ttf`, `hind_semibold.ttf`, `hind_bold.ttf` (the workflow downloads them), then
`./gradlew assembleRelease`.

`keystore/sideload.jks` is a non-secret key for the direct-download APK only (so updates install over each other). The Google Play AAB is built unsigned (`-PunsignedBundle=true`) and signed afterwards with the private upload key, which is not in this repo.
