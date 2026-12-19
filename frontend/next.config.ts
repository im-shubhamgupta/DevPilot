import type { NextConfig } from "next";

// Where Next.js forwards /api and /sanctum in development (docs/03-architecture.md §3.3).
// In production Nginx routes these paths, so the browser always uses one origin.
const backend = process.env.BACKEND_INTERNAL_URL ?? "http://127.0.0.1:8000";

const nextConfig: NextConfig = {
  /* config options here */
  // Lets the dev server accept requests through the local Apache vhost (docker/apache/devpilot.in.conf).
  allowedDevOrigins: ["devpilot.in"],
  cacheComponents: true,
  partialPrefetching: true,
  turbopack: {
    rules: {
      "*.css": {
        loaders: ["@tailwindcss/turbopack"],
        as: "*.css",
      },
    },
  },
  async rewrites() {
    return [
      { source: "/api/:path*", destination: `${backend}/api/:path*` },
      { source: "/sanctum/:path*", destination: `${backend}/sanctum/:path*` },
    ];
  },
};

export default nextConfig;
