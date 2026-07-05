# FrenchFlash Local OuteTTS

This folder runs two services:

- `llama_tts`: llama.cpp server hosting the OuteTTS GGUF model for token generation.
- `outetts_api`: a small OpenAI-compatible wrapper that calls `llama_tts`, decodes OuteTTS audio tokens with the OuteTTS DAC decoder, and returns WAV audio from `/v1/audio/speech`.

FrenchFlash should point the llama.cpp/local TTS base URL to:

```text
http://localhost:8082
```

Use `EN-FEMALE-1-NEUTRAL` for the built-in speaker.

## Start

```bash
./restart.sh
```

## Smoke Tests

From `hanna`:

```bash
curl http://localhost:8082/health
curl http://localhost:8082/v1/models
curl -o bonjour.wav \
  -H 'Content-Type: application/json' \
  -d '{"input":"bonjour","voice":"EN-FEMALE-1-NEUTRAL","response_format":"wav"}' \
  http://localhost:8082/v1/audio/speech
```

The first build can take a while because it installs Python audio dependencies.
