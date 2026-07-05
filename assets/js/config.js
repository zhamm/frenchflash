(function () {
    'use strict';

    const voicesByModel = {
        'tts-1': ['alloy', 'echo', 'fable', 'onyx', 'nova', 'shimmer'],
        'tts-1-hd': ['alloy', 'echo', 'fable', 'onyx', 'nova', 'shimmer'],
        'gpt-4o-mini-tts': ['alloy', 'ash', 'ballad', 'coral', 'echo', 'fable', 'nova', 'onyx', 'sage', 'shimmer'],
    };

    function labelForVoice(voice) {
        return voice.charAt(0).toUpperCase() + voice.slice(1);
    }

    function updateVoiceOptions(form, preserveCurrent = false) {
        const modelSelect = form.querySelector('.tts-model-select');
        const voiceSelect = form.querySelector('.tts-voice-select');
        if (!modelSelect || !voiceSelect) return;

        const currentVoice = voiceSelect.value || voiceSelect.dataset.currentVoice || 'alloy';
        const voices = voicesByModel[modelSelect.value] || voicesByModel['tts-1'];
        voiceSelect.innerHTML = '';
        const availableVoices = [...voices];
        if (preserveCurrent && currentVoice && !availableVoices.includes(currentVoice)) {
            availableVoices.push(currentVoice);
        }
        availableVoices.forEach((voice) => {
            const option = document.createElement('option');
            option.value = voice;
            option.textContent = labelForVoice(voice);
            voiceSelect.appendChild(option);
        });
        voiceSelect.value = availableVoices.includes(currentVoice) ? currentVoice : availableVoices[0];
        voiceSelect.dataset.currentVoice = voiceSelect.value;
    }

    function activeProvider(form) {
        return form.querySelector('.tts-provider-select')?.value || 'openai';
    }

    function updateProviderFields(form) {
        const provider = activeProvider(form);
        form.querySelectorAll('.tts-provider-settings').forEach((fieldset) => {
            const isActive = fieldset.dataset.provider === provider;
            fieldset.classList.toggle('opacity-75', !isActive);
            fieldset.querySelectorAll('input, select, textarea').forEach((field) => {
                field.disabled = false;
            });
        });
    }

    function activeProviderField(form, suffix) {
        const provider = activeProvider(form);
        return form.querySelector(`[name="tts_${provider}_${suffix}"]`);
    }

    document.querySelectorAll('.config-form').forEach((form) => {
        updateVoiceOptions(form);
        updateProviderFields(form);
        form.querySelector('.tts-provider-select')?.addEventListener('change', () => updateProviderFields(form));
        form.querySelector('.tts-model-select')?.addEventListener('change', () => updateVoiceOptions(form));
        form.querySelector('.tts-voice-select')?.addEventListener('change', (event) => {
            event.currentTarget.dataset.currentVoice = event.currentTarget.value;
        });
    });

    document.querySelectorAll('.tts-test-button').forEach((testButton) => testButton.addEventListener('click', async (event) => {
        const button = event.currentTarget;
        const container = button.closest('.tab-pane, .card-body') || document;
        const form = container.querySelector('.config-form');
        const phrase = container.querySelector('.tts-test-phrase')?.value.trim();
        if (!phrase) {
            showToast('Enter a phrase to test.', 'warning');
            return;
        }
        const original = button.textContent;
        button.disabled = true;
        button.innerHTML = '<span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>Testing';
        try {
            const result = await apiPost('api/pronounce.php', {
                text: phrase,
                tts_enabled: form?.querySelector('[name="tts_enabled"]')?.checked ? '1' : '0',
                tts_provider: form ? activeProvider(form) : '',
                tts_base_url: form ? activeProviderField(form, 'base_url')?.value || '' : '',
                tts_api_key: form ? activeProviderField(form, 'api_key')?.value || '' : '',
                tts_model: form ? activeProviderField(form, 'model')?.value || '' : '',
                tts_voice: form ? activeProviderField(form, 'voice')?.value || '' : '',
                tts_speed: form ? activeProviderField(form, 'speed')?.value || '' : '',
            });
            if (!result.success) {
                showToast(result.message || 'TTS test failed.', 'error');
                return;
            }
            new Audio(result.audio_url).play().then(() => showToast('TTS test success.', 'success')).catch(() => showToast('Browser blocked audio playback.', 'warning'));
        } catch (error) {
            showToast('TTS test failed. Check your connection and try again.', 'error');
        } finally {
            button.disabled = false;
            button.textContent = original;
        }
    }));
}());