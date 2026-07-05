from __future__ import annotations

import io
import json
import logging
import os
import tempfile
import time
from functools import lru_cache
from pathlib import Path
from typing import Any
from urllib.parse import urljoin

from fastapi import FastAPI, HTTPException, Response
from fastapi.exceptions import RequestValidationError
from fastapi.responses import JSONResponse
from pydantic import BaseModel, Field
import requests
import soundfile as sf
import torch

import outetts


logger = logging.getLogger("outetts_api")


DEFAULT_MODEL_PATH = os.getenv("OUTETTS_MODEL_PATH", "/models/Llama-OuteTTS-1.0-1B-Q8_0.gguf")
DEFAULT_TOKENIZER_PATH = os.getenv("OUTETTS_TOKENIZER_PATH", "OuteAI/Llama-OuteTTS-1.0-1B")
DEFAULT_SERVER_HOST = os.getenv("OUTETTS_LLAMA_SERVER", "http://llama_tts:8081")
DEFAULT_SPEAKER = os.getenv("OUTETTS_DEFAULT_SPEAKER", "EN-FEMALE-1-NEUTRAL")
DEFAULT_MAX_LENGTH = int(os.getenv("OUTETTS_MAX_LENGTH", "8192"))
SPEAKER_ALIASES = {
    "fr-female-1-neutral": "EN-FEMALE-1-NEUTRAL",
}

app = FastAPI(title="FrenchFlash OuteTTS API", version="1.0.0")


def install_llamacpp_server_special_token_patch() -> None:
    from outetts.models.config import GenerationConfig
    from outetts.models.llamacpp_server import LlamaCPPServerModel

    if getattr(LlamaCPPServerModel, "_frenchflash_special_patch", False):
        return

    def _generate_stream(self: Any, input_ids: str, config: GenerationConfig) -> Any:
        request_config = {
            "top_p": config.sampler_config.top_p,
            "top_k": config.sampler_config.top_k,
            "min_p": config.sampler_config.min_p,
            "stream": True,
            "repeat_penalty": config.sampler_config.repetition_penalty,
            "repeat_last_n": config.sampler_config.repetition_range,
            "temperature": config.sampler_config.temperature,
            "stop": ["<|im_end|>"],
            "n_predict": config.max_length,
            "prompt": input_ids,
            "special": True,
            "add_special": False,
        }
        response = requests.post(urljoin(config.server_host, "/completion"), json=request_config, stream=True, timeout=120)
        response.raise_for_status()
        for line in response.iter_lines():
            if not line:
                continue
            try:
                text = json.loads(line.decode("utf-8").replace("data: ", ""))["content"]
                if not text:
                    time.sleep(0.001)
                    continue
                yield text
            except Exception as exc:
                logger.warning("Failed to parse llama.cpp stream line: %s", exc)

    LlamaCPPServerModel._generate_stream = _generate_stream

    def _generate(self: Any, input_ids: str, config: GenerationConfig) -> list[int]:
        prompt_tokens = self.tokenizer.encode(input_ids, add_special_tokens=False) if isinstance(input_ids, str) else input_ids
        request_config = {
            "top_p": config.sampler_config.top_p,
            "top_k": config.sampler_config.top_k,
            "min_p": config.sampler_config.min_p,
            "stream": False,
            "repeat_penalty": config.sampler_config.repetition_penalty,
            "repeat_last_n": config.sampler_config.repetition_range,
            "temperature": config.sampler_config.temperature,
            "stop": [],
            "n_predict": config.max_length,
            "prompt": prompt_tokens,
            "return_tokens": True,
        }
        response = requests.post(urljoin(config.server_host, "/completion"), json=request_config, timeout=180)
        response.raise_for_status()
        data = response.json()
        tokens = data.get("tokens") or []
        if not tokens:
            logger.warning("llama.cpp returned no token ids. content=%r", data.get("content", "")[:500])
        return tokens

    LlamaCPPServerModel._generate = _generate
    LlamaCPPServerModel._frenchflash_special_patch = True


install_llamacpp_server_special_token_patch()


class SpeechRequest(BaseModel):
    model: str | None = None
    input: str = Field(min_length=1)
    voice: str | None = None
    response_format: str = "wav"
    speed: float = Field(default=1.0, ge=0.25, le=4.0)
    instructions: str | None = None


@lru_cache(maxsize=1)
def get_interface() -> Any:
    try:
        config = outetts.ModelConfig(
            model_path=DEFAULT_MODEL_PATH,
            tokenizer_path=DEFAULT_TOKENIZER_PATH,
            interface_version=outetts.InterfaceVersion.V3,
            backend=outetts.Backend.LLAMACPP_SERVER,
            max_seq_length=DEFAULT_MAX_LENGTH,
        )
        return outetts.Interface(config=config)
    except Exception as exc:
        logger.exception("Failed to initialize OuteTTS interface")
        raise RuntimeError(f"Failed to initialize OuteTTS interface: {exc}") from exc


@lru_cache(maxsize=16)
def get_speaker(voice: str) -> dict[str, Any]:
    try:
        interface = get_interface()
        normalized_voice = voice.strip() or DEFAULT_SPEAKER
        normalized_voice = SPEAKER_ALIASES.get(normalized_voice.lower(), normalized_voice)
        if normalized_voice.lower().endswith(".json") or "/" in normalized_voice or "\\" in normalized_voice:
            speaker_path = Path(normalized_voice)
            if not speaker_path.is_absolute():
                speaker_path = Path("/speakers") / speaker_path
            if not speaker_path.is_file():
                raise HTTPException(status_code=422, detail=f"Speaker profile not found: {normalized_voice}")
            return interface.load_speaker(str(speaker_path))
        return interface.load_default_speaker(normalized_voice)
    except HTTPException:
        raise
    except Exception as exc:
        logger.exception("Failed to load OuteTTS speaker")
        raise RuntimeError(f"Failed to load OuteTTS speaker '{voice}': {exc}") from exc


def output_to_wav_bytes(output: Any) -> bytes:
    with tempfile.NamedTemporaryFile(suffix=".wav", delete=False) as tmp:
        tmp_path = Path(tmp.name)
    try:
        output.save(str(tmp_path))
        return tmp_path.read_bytes()
    finally:
        tmp_path.unlink(missing_ok=True)


def sampler_config() -> Any:
    return outetts.SamplerConfig(
        temperature=0.4,
        repetition_penalty=1.1,
        repetition_range=64,
        top_k=40,
        top_p=0.9,
        min_p=0.05,
    )


def generate_audio_tensor(interface: Any, text: str, speaker: dict[str, Any]) -> torch.Tensor:
    prompt = interface.prepare_prompt(text, speaker)
    generated_tokens = interface.model._generate(
        prompt,
        outetts.GenerationConfig(
            text=text,
            generation_type=outetts.GenerationType.CHUNKED,
            speaker=speaker,
            sampler_config=sampler_config(),
            max_length=DEFAULT_MAX_LENGTH,
            server_host=DEFAULT_SERVER_HOST,
        ),
    )
    audio_codes = interface.prompt_processor.extract_audio_from_tokens(generated_tokens)
    if not audio_codes or not audio_codes[0] or not audio_codes[1]:
        generated_text = interface.prompt_processor.tokenizer.decode(generated_tokens, skip_special_tokens=False)
        raise RuntimeError(
            "No decodable OuteTTS audio tokens were generated. "
            f"tokens={len(generated_tokens)} c1={generated_text.count('<|c1_')} c2={generated_text.count('<|c2_')}"
        )

    code_tensor = torch.tensor([audio_codes], dtype=torch.int64).to(interface.audio_codec.device)
    return interface.audio_codec.decode(code_tensor)


def wav_bytes_from_audio(audio: torch.Tensor, sample_rate: int) -> bytes:
    audio_data = audio.detach().cpu().squeeze().numpy()
    buffer = io.BytesIO()
    sf.write(buffer, audio_data, sample_rate, format="WAV", subtype="PCM_16")
    return buffer.getvalue()


@app.exception_handler(HTTPException)
def http_exception_handler(_request: Any, exc: HTTPException) -> JSONResponse:
    return JSONResponse(status_code=exc.status_code, content={"detail": exc.detail})


@app.exception_handler(RequestValidationError)
def validation_exception_handler(_request: Any, exc: RequestValidationError) -> JSONResponse:
    return JSONResponse(status_code=422, content={"detail": exc.errors()})


@app.exception_handler(Exception)
def unhandled_exception_handler(_request: Any, exc: Exception) -> Response:
    logger.exception("Unhandled OuteTTS API error")
    return JSONResponse(status_code=500, content={"detail": str(exc)})


@app.get("/health")
def health() -> dict[str, str]:
    return {"status": "ok"}


@app.get("/debug")
def debug() -> dict[str, Any]:
    result: dict[str, Any] = {
        "model_path": DEFAULT_MODEL_PATH,
        "tokenizer_path": DEFAULT_TOKENIZER_PATH,
        "server_host": DEFAULT_SERVER_HOST,
        "default_speaker": DEFAULT_SPEAKER,
    }
    try:
        interface = get_interface()
        result["interface"] = type(interface).__name__
    except Exception as exc:
        result["interface_error"] = str(exc)
    try:
        speaker = get_speaker(DEFAULT_SPEAKER)
        result["speaker_keys"] = sorted(speaker.keys())
    except Exception as exc:
        result["speaker_error"] = str(exc)

    return result


@app.get("/debug/generate")
def debug_generate(text: str = "bonjour") -> dict[str, Any]:
    interface = get_interface()
    speaker = get_speaker(DEFAULT_SPEAKER)
    prompt = interface.prepare_prompt(text, speaker)
    generated_tokens = interface.model._generate(
        prompt,
        outetts.GenerationConfig(
            text=text,
            generation_type=outetts.GenerationType.CHUNKED,
            speaker=speaker,
            sampler_config=sampler_config(),
            max_length=DEFAULT_MAX_LENGTH,
            server_host=DEFAULT_SERVER_HOST,
        )
    )
    audio_codes = interface.prompt_processor.extract_audio_from_tokens(generated_tokens)
    generated_text = interface.prompt_processor.tokenizer.decode(generated_tokens, skip_special_tokens=False)
    return {
        "token_count": len(generated_tokens),
        "text_length": len(generated_text),
        "audio_codebook_1_count": len(audio_codes[0]),
        "audio_codebook_2_count": len(audio_codes[1]),
        "c1_count": generated_text.count("<|c1_"),
        "c2_count": generated_text.count("<|c2_"),
        "audio_start_count": generated_text.count("<|audio_start|>"),
        "audio_end_count": generated_text.count("<|audio_end|>"),
        "word_start_count": generated_text.count("<|word_start|>"),
        "start": generated_text[:500],
    }


@app.get("/voices")
def voices() -> dict[str, list[str]]:
    return {"voices": ["EN-FEMALE-1-NEUTRAL"]}


@app.get("/v1/models")
def models() -> dict[str, Any]:
    model_name = Path(DEFAULT_MODEL_PATH).name
    return {
        "object": "list",
        "data": [
            {
                "id": model_name,
                "object": "model",
                "owned_by": "local-outetts",
            }
        ],
    }


@app.post("/v1/audio/speech")
def speech(request: SpeechRequest) -> Response:
    text = request.input.strip()
    if not text:
        raise HTTPException(status_code=422, detail="Input text is required.")

    if request.response_format.lower() not in {"wav", "mp3"}:
        raise HTTPException(status_code=422, detail="Only wav output is available from the local OuteTTS wrapper.")

    try:
        interface = get_interface()
        speaker = get_speaker(request.voice or DEFAULT_SPEAKER)
        audio = generate_audio_tensor(interface, text, speaker)
        wav_bytes = wav_bytes_from_audio(audio, interface.audio_codec.sr)
    except Exception as exc:
        logger.exception("OuteTTS speech generation failed")
        raise HTTPException(status_code=500, detail=str(exc)) from exc

    return Response(content=wav_bytes, media_type="audio/wav")
