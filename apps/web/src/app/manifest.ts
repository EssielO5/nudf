import type { MetadataRoute } from "next";

export default function manifest(): MetadataRoute.Manifest {
  return {
    name: "Nùdutin",
    short_name: "Nùdutin",
    description:
      "Découvrez les restaurants autour de vous et leurs menus vérifiés à Cotonou.",
    start_url: "/",
    display: "standalone",
    background_color: "#f4e9d8",
    theme_color: "#0e4d3a",
    icons: [
      {
        src: "/icon-192.png",
        sizes: "192x192",
        type: "image/png",
      },
      {
        src: "/icon-512.png",
        sizes: "512x512",
        type: "image/png",
      },
    ],
  };
}