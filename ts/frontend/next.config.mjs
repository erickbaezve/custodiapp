/** La interfaz llama a /api/* y Next lo reenvía al backend Node (API_URL), así no hay problemas de CORS. */
const API = process.env.API_URL || "http://localhost:8080";
export default {
  reactStrictMode: true,
  async rewrites() { return [{ source: "/api/:path*", destination: `${API}/api/:path*` }]; },
};
