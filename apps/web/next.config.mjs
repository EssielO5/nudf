import createNextIntlPlugin from "next-intl/plugin";
import withPwaInit from "@ducanh2912/next-pwa";

const withPwa = withPwaInit({
  dest: "public",
  cacheOnFrontEndNav: true,
  aggressiveFrontEndNavCaching: true,
  reloadOnOnline: true,
  disable: false,
  workboxOptions: {
    disableDevLogs: true,
  },
});

const withNextIntl = createNextIntlPlugin("./src/i18n/request.ts");

/** @type {import('next').NextConfig} */
const nextConfig = {
  reactStrictMode: true,
  images: {
    // Évite les candidats 3840px inutiles (et le 400 du service worker) :
    // les photos sources font 1200–1800 px de large.
    deviceSizes: [390, 640, 768, 1024, 1280, 1440, 1600],
  },
};

export default withNextIntl(withPwa(nextConfig));
