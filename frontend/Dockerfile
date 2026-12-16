# Stage 1: Build Vue 3 + Vite SPA
FROM node:20.20.2-alpine AS builder

WORKDIR /app

# Copy package manifests and install dependencies
COPY package*.json ./
RUN npm ci

# Copy source files
COPY . .

# Build argument for API URL (defaults to /api for reverse proxy)
ARG VITE_API_URL=/api
ENV VITE_API_URL=$VITE_API_URL

# Compile production assets
RUN npm run build

# Stage 2: Serve through unprivileged Nginx reverse proxy (non-root UID 101)
FROM nginxinc/nginx-unprivileged:1.31.7-alpine3.24

# Apply targeted pinned security patches for Alpine 3.24 packages before dropping to UID 101
USER 0
RUN apk add --no-cache \
    brotli-libs=1.2.1-r0 \
    busybox=1.37.0-r32 \
    busybox-binsh=1.37.0-r32 \
    ssl_client=1.37.0-r32 \
    curl=8.23.0-r0 \
    libcurl=8.23.0-r0 \
    libcrypto3=3.5.10-r0 \
    libssl3=3.5.10-r0 \
    libexpat=2.11.0-r0 \
    libxml2=2.13.9-r5 \
    libxslt=1.1.43-r4 \
    musl=1.2.6-r3 \
    musl-utils=1.2.6-r3 \
    zlib=1.4-r0

# Copy built static assets from builder stage
COPY --from=builder --chown=101:101 /app/dist /usr/share/nginx/html

# Copy custom Nginx configuration (port 8080 for non-root runtime)
COPY --chown=101:101 nginx.conf /etc/nginx/conf.d/default.conf

USER 101

EXPOSE 8080

CMD ["nginx", "-g", "daemon off;"]
