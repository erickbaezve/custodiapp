import type { Metadata, Viewport } from "next";
import "./globals.css";

export const metadata: Metadata = { title: "Rastreo Carga Crítica", description: "Seguimiento de camiones con carga crítica" };
export const viewport: Viewport = { width: "device-width", initialScale: 1, themeColor: "#16202b" };

export default function RootLayout({ children }: { children: React.ReactNode }) {
  return (
    <html lang="es">
      <body>{children}</body>
    </html>
  );
}
