# syntax=docker/dockerfile:1
# Plain cargo instead of the Tauri CLI: the CLI watches files and fails where the host's inotify instances are used up.
# Builds the standalone app's Linux binary and a runtime image for the Xvfb check. Context: desktop/standalone/tauri
# after scripts/stage-tauri.sh.  docker build --target bundles --output type=local,dest=build desktop/standalone/tauri
FROM rust:1-bookworm AS build

RUN apt-get update && apt-get install -y --no-install-recommends \
        build-essential curl wget file unzip xz-utils \
        libwebkit2gtk-4.1-dev libxdo-dev libssl-dev libayatana-appindicator3-dev librsvg2-dev \
    && apt-get clean && find /var/lib/apt/lists -type f -delete

ENV BUN_INSTALL=/usr/local/bun
ENV PATH=$BUN_INSTALL/bin:$PATH
RUN curl -fsSL https://bun.sh/install | bash

ENV APPIMAGE_EXTRACT_AND_RUN=1
ENV NO_STRIP=1

WORKDIR /app
COPY src-tauri ./src-tauri
COPY dist ./dist

RUN --mount=type=cache,target=/usr/local/cargo/registry \
    --mount=type=cache,target=/usr/local/cargo/git \
    --mount=type=cache,target=/app/src-tauri/target \
    cd src-tauri \
    && cargo build --release --features tauri/custom-protocol \
    && mkdir -p /out \
    && cp target/release/news-aggregator-standalone Cargo.lock /out/

FROM scratch AS bundles
COPY --from=build /out/ /

FROM debian:bookworm-slim AS run
RUN apt-get update && apt-get install -y --no-install-recommends \
        libwebkit2gtk-4.1-0 xvfb xauth xdotool imagemagick x11-utils \
        ca-certificates fonts-dejavu dbus-x11 libgl1-mesa-dri \
    && apt-get clean && find /var/lib/apt/lists -type f -delete
COPY --from=build /out/news-aggregator-standalone /usr/local/bin/news-aggregator-standalone
