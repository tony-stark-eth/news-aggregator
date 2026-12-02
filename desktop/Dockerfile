# syntax=docker/dockerfile:1
# Builds the Linux bundles (deb, AppImage) and a runtime image for the Xvfb check.
#   docker build --target bundles --output type=local,dest=build desktop
FROM rust:1-bookworm AS build

RUN apt-get update && apt-get install -y --no-install-recommends \
        build-essential curl wget file unzip xz-utils \
        libwebkit2gtk-4.1-dev libxdo-dev libssl-dev libayatana-appindicator3-dev librsvg2-dev \
    && apt-get clean && find /var/lib/apt/lists -type f -delete

ENV BUN_INSTALL=/usr/local/bun
ENV PATH=$BUN_INSTALL/bin:$PATH
RUN curl -fsSL https://bun.sh/install | bash

# AppImage tooling runs without FUSE inside the container.
ENV APPIMAGE_EXTRACT_AND_RUN=1
ENV NO_STRIP=1

WORKDIR /app
COPY package.json bun.lock* ./
RUN bun install

COPY ui ./ui
COPY src-tauri ./src-tauri

RUN --mount=type=cache,target=/usr/local/cargo/registry \
    --mount=type=cache,target=/usr/local/cargo/git \
    --mount=type=cache,target=/app/src-tauri/target \
    bunx tauri build --bundles deb,appimage \
    && mkdir -p /out/bundle \
    && cp src-tauri/target/release/news-aggregator-desktop src-tauri/Cargo.lock /out/ \
    && cp src-tauri/target/release/bundle/deb/*.deb src-tauri/target/release/bundle/appimage/*.AppImage /out/bundle/

FROM scratch AS bundles
COPY --from=build /out/ /

# Runtime for repeatable screenshots: virtual display, input and capture tools, no build chain.
FROM debian:bookworm-slim AS run
RUN apt-get update && apt-get install -y --no-install-recommends \
        libwebkit2gtk-4.1-0 libayatana-appindicator3-1 xvfb xauth xdotool imagemagick x11-utils \
        ca-certificates fonts-dejavu dbus-x11 libgl1-mesa-dri dunst \
    && apt-get clean && find /var/lib/apt/lists -type f -delete
COPY --from=build /out/news-aggregator-desktop /usr/local/bin/news-aggregator-desktop
