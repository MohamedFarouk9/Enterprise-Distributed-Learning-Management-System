import { createServer } from "node:http";
import { Server } from "socket.io";

const PORT = Number(process.env.REALTIME_PORT ?? 4000);
const CORS_ORIGIN = process.env.CORS_ORIGIN ?? "http://localhost:3000";

const httpServer = createServer((req, res) => {
  if (req.url === "/health") {
    res.writeHead(200, { "Content-Type": "application/json" });
    res.end(JSON.stringify({ status: "ok", service: "realtime-gateway" }));
    return;
  }
  res.writeHead(404);
  res.end();
});

const io = new Server(httpServer, {
  cors: {
    origin: CORS_ORIGIN,
    credentials: true,
  },
});

io.on("connection", (socket) => {
  // Feature 5 (video status), Feature 9 (notifications), Feature 10 (chat/Q&A)
  // will attach JWT handshake auth + Redis Pub/Sub adapter here.
  socket.emit("gateway:ready", { service: "realtime-gateway" });
});

httpServer.listen(PORT, () => {
  console.log(`[realtime-gateway] listening on http://localhost:${PORT}`);
});
