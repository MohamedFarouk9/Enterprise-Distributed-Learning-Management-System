from fastapi import FastAPI

app = FastAPI(
    title="Enterprise LMS — AI Service",
    version="0.1.0",
    description="Decoupled, toggleable AI Engine with Circuit Breaker & Kill-Switch enforcement.",
)


@app.get("/health")
async def health() -> dict[str, str]:
    """Liveness probe for Kubernetes & local dev."""
    return {"status": "ok", "service": "ai-service"}
