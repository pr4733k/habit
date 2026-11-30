# Habit for Android

Install [Habit.apk](https://github.com/pr4733k/habit/releases/latest/download/Habit.apk) on Android 8 or later. Open Habit, enter the HTTPS address of your own install and its log password, then add **Habit** from your home screen’s widget picker. The app encrypts the session with a key in Android Keystore and uses the site’s timezone for the day shown.

The app opens the same Daily interface as your website, including the calendar and Workout tab. **Add a note** opens a native text box. **Connection** lets you change your Habit server. Your password is used to sign in; the saved session is encrypted with Android Keystore.

The widget normally shows rings, macros and water, with compact **Workout** and **Add a note** buttons. It switches to workout controls while a session is active and returns to daily stats when you finish. New widgets default to two rows; resize an existing widget once to use the smaller footprint. A taller active widget shows the full queue, while a small widget shows the current exercise and **Edit sets** / **Finish**.

Exercises save separately. A newly named exercise can use OpenRouter once for a saved muscle mapping. Pending saves stay on the phone and retry when connected. If an exercise changed elsewhere, review it before replacing its saved sets. Finish leaves unlogged exercises incomplete. Choose an exercise count in the planner, or increase the total mid-session to append movements while preserving saved sets and drafts. Deploy the current Habit PHP files to enable these changes.

Tap **+** beside Water to add 100 mL without AI. Notes use the server’s processing queue. The widget refreshes after your saves and requests background updates every 15 minutes; Android may delay those checks. Use the refresh icon for changes logged on another device. It does not require the computer to be running.

## Build from source

The note composer also offers **Repeat meal** and **Scan label**. Scanning opens the private web flow with camera/gallery choices, a compact label preview, and an amount-eaten field. Photos are sent privately to OpenRouter and discarded by the server. They are not added to your public calendar. Repeat meals use saved foods with a fresh quantity each time.

Progression cues appear under previous sets in the app and workout widget. They suggest a next rep target, or a small load increase after repeated completed performances above the target. Cues leave the prefilled weights and reps unchanged.

Use JDK 17 and Android SDK 35. From this directory run:

```sh
./gradlew :app:testReleaseUnitTest :app:assembleRelease
```

On Windows, use `.\gradlew.bat` in place of `./gradlew`. The build writes `app/build/outputs/apk/release/app-release-unsigned.apk`. For local development, `:app:assembleDebug` makes an APK signed with the local debug key. GitHub Releases publishes a separately signed APK. Android requires updates to use the same signing key as the installed app.
