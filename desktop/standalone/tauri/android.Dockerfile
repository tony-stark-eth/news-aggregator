# syntax=docker/dockerfile:1
# Android build of the standalone app and an emulator image to measure it (package 8c). Context: desktop/standalone/tauri
# after `scripts/stage-tauri.sh asyncify jspi` (Android's WebView picks JSPI when it is new enough). The output holds
# a debug-signed APK and the aligned unsigned one, which the release workflow signs with the release key.
#   docker build -f android.Dockerfile --target apk --output type=local,dest=build/android .
#   docker build -f android.Dockerfile --target emulator -t news-aggregator-standalone-emulator .
FROM rust:1-bookworm AS sdk

RUN apt-get update && apt-get install -y --no-install-recommends \
        openjdk-17-jdk-headless unzip curl ca-certificates nodejs npm \
    && apt-get clean && find /var/lib/apt/lists -type f -delete

ENV ANDROID_HOME=/opt/android-sdk
ENV NDK_HOME=$ANDROID_HOME/ndk/29.0.14206865
ENV PATH=$ANDROID_HOME/cmdline-tools/latest/bin:$ANDROID_HOME/platform-tools:$ANDROID_HOME/emulator:$PATH
RUN curl -fsSL -o /tmp/tools.zip https://dl.google.com/android/repository/commandlinetools-linux-13114758_latest.zip \
    && mkdir -p $ANDROID_HOME/cmdline-tools \
    && unzip -q /tmp/tools.zip -d $ANDROID_HOME/cmdline-tools \
    && mv $ANDROID_HOME/cmdline-tools/cmdline-tools $ANDROID_HOME/cmdline-tools/latest \
    && rm /tmp/tools.zip \
    && yes | sdkmanager --licenses >/dev/null \
    && sdkmanager "platform-tools" "platforms;android-36" "platforms;android-37.0" "build-tools;36.0.0" "ndk;29.0.14206865" >/dev/null

RUN rustup target add aarch64-linux-android x86_64-linux-android \
    && npm install --global @tauri-apps/cli@^2

FROM sdk AS build
ARG TARGETS="x86_64 aarch64"
# The Tauri CLI always watches its config. inotify instances are counted per user ID across the host, and root
# often has none left (limit 128): build as a user of its own.
RUN useradd --uid 10001 --create-home builder \
    && mkdir -p /app /out && chown builder /app /out /opt/android-sdk
USER builder
ENV CARGO_HOME=/home/builder/.cargo
RUN mkdir -p $CARGO_HOME && ln -s /usr/local/cargo/bin $CARGO_HOME/bin
WORKDIR /app
COPY --chown=builder src-tauri ./src-tauri
COPY --chown=builder dist ./dist
COPY --chown=builder android ./android
# largeHeap: the app bundle and the runtime pass through the Java heap once on their way to the web view
RUN --mount=type=cache,target=/home/builder/.cargo/registry,uid=10001 \
    --mount=type=cache,target=/home/builder/.cargo/git,uid=10001 \
    --mount=type=cache,target=/home/builder/.gradle,uid=10001 \
    --mount=type=cache,target=/app/src-tauri/target,uid=10001 \
    tauri android init --ci \
    && sed -i 's/<application/<application android:largeHeap="true"/' src-tauri/gen/android/app/src/main/AndroidManifest.xml \
    && ACTIVITY=$(find src-tauri/gen/android/app/src/main -name MainActivity.kt) \
    && echo "generated MainActivity:" && cat "$ACTIVITY" && cp android/MainActivity.kt "$ACTIVITY" \
    && tauri android build --ci --apk $(for t in $TARGETS; do printf -- '--target %s ' "$t"; done) \
    && APK=$(find src-tauri/gen/android/app/build/outputs/apk -name '*release-unsigned.apk' | head -1) \
    && keytool -genkeypair -keystore /tmp/debug.keystore -storepass android -keypass android -alias debug \
        -keyalg RSA -validity 3650 -dname "CN=Android Debug" >/dev/null 2>&1 \
    && $ANDROID_HOME/build-tools/36.0.0/zipalign -f 4 "$APK" /tmp/aligned.apk \
    && $ANDROID_HOME/build-tools/36.0.0/apksigner sign --ks /tmp/debug.keystore --ks-pass pass:android \
        --out /out/news-aggregator-standalone.apk /tmp/aligned.apk \
    && cp /tmp/aligned.apk /out/news-aggregator-standalone-unsigned.apk \
    && ls -la /out

FROM scratch AS apk
COPY --from=build /out/ /

# Headless emulator with KVM: docker run --device /dev/kvm ...
FROM sdk AS emulator
RUN apt-get update && apt-get install -y --no-install-recommends \
        libpulse0 libnss3 libxcomposite1 libxcursor1 libxi6 libxtst6 libasound2 libgl1 libxkbfile1 libdbus-1-3 \
        libxdamage1 libxrandr2 libxkbcommon0 libbsd0 \
    && apt-get clean && find /var/lib/apt/lists -type f -delete \
    && sdkmanager "emulator" "system-images;android-36;google_apis;x86_64" >/dev/null \
    && echo no | avdmanager create avd -n standalone -k "system-images;android-36;google_apis;x86_64" -d pixel_6
COPY --from=build /out/news-aggregator-standalone.apk /apk/
