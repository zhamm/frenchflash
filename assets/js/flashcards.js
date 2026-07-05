(function () {
    'use strict';

    let deck = [];
    let currentIndex = 0;
    let totalAtStart = 0;
    let completedThisSession = 0;
    let active = false;
    let currentCard = null;
    let studyDirection = 'fr-en';
    const preloadedAudioUrls = new Map();

    const shell = document.querySelector('.flashcard-shell');
    const startBtn = document.getElementById('startSession');
    const directionToggle = document.getElementById('directionToggle');
    const stopBtn = document.getElementById('stopSession');
    const nextBtn = document.getElementById('nextCard');
    const previousArrowBtn = document.getElementById('previousCardArrow');
    const nextArrowBtn = document.getElementById('nextCardArrow');
    const cardPanel = document.getElementById('cardPanel');
    const emptyState = document.getElementById('emptyState');
    const frenchText = document.getElementById('frenchText');
    const englishText = document.getElementById('englishText');
    const revealBtn = document.getElementById('revealEnglish');
    const completeCheck = document.getElementById('completeCard');
    const speakBtn = document.getElementById('speakCard');
    const progressCount = document.getElementById('progressCount');
    const completedCount = document.getElementById('completedCount');
    const remainingCount = document.getElementById('remainingCount');
    const startSpinner = startBtn?.querySelector('.spinner-border');
    const startLabel = startBtn?.querySelector('.start-label');

    function shuffle(cards) {
        const copy = [...cards];
        for (let index = copy.length - 1; index > 0; index--) {
            const randomIndex = Math.floor(Math.random() * (index + 1));
            [copy[index], copy[randomIndex]] = [copy[randomIndex], copy[index]];
        }
        return copy;
    }

    function setControls(isActive) {
        active = isActive;
        startBtn.disabled = isActive;
        if (directionToggle) directionToggle.disabled = isActive;
        stopBtn.disabled = !isActive;
        updateNavigationButtons();
    }

    function setStartLoading(isLoading) {
        if (!startBtn) return;
        startBtn.disabled = isLoading || active;
        startBtn.setAttribute('aria-busy', isLoading ? 'true' : 'false');
        startSpinner?.classList.toggle('d-none', !isLoading);
        if (startLabel) startLabel.textContent = isLoading ? 'Loading...' : 'Start';
        if (directionToggle) directionToggle.disabled = isLoading || active;
    }

    function updateNavigationButtons() {
        const canGoPrevious = active && currentIndex > 0;
        const canGoNext = active && currentIndex < deck.length - 1;
        nextBtn.disabled = !canGoNext;
        if (previousArrowBtn) previousArrowBtn.disabled = !canGoPrevious;
        if (nextArrowBtn) nextArrowBtn.disabled = !canGoNext;
    }

    function updateStats() {
        const shownPosition = active && currentCard ? Math.min(currentIndex + 1, totalAtStart) : 0;
        progressCount.textContent = `${shownPosition} / ${totalAtStart}`;
        completedCount.textContent = String(completedThisSession);
        remainingCount.textContent = String(Math.max(deck.length - currentIndex, 0));
    }

    async function incrementShown(id) {
        await apiPost('api/increment_shown.php', { id });
    }

    function displayCard() {
        if (!active || currentIndex >= deck.length) {
            cardPanel.classList.add('d-none');
            emptyState.classList.remove('d-none');
            setControls(false);
            currentCard = null;
            updateStats();
            return;
        }
        currentCard = deck[currentIndex];
        const showingFrenchFirst = studyDirection === 'fr-en';
        frenchText.textContent = showingFrenchFirst ? currentCard.french_text : currentCard.english_text;
        englishText.textContent = showingFrenchFirst ? currentCard.english_text : currentCard.french_text;
        revealBtn.textContent = showingFrenchFirst ? 'Reveal English' : 'Reveal French';
        englishText.classList.add('d-none');
        completeCheck.checked = false;
        speakBtn.classList.toggle('d-none', shell.dataset.ttsEnabled !== '1');
        cardPanel.classList.remove('d-none');
        emptyState.classList.add('d-none');
        updateNavigationButtons();
        updateStats();
        incrementShown(currentCard.id);
    }

    async function startSession() {
        studyDirection = directionToggle?.checked ? 'en-fr' : 'fr-en';
        setStartLoading(true);
        try {
            const result = await apiPost('api/get_cards.php');
            if (!result.success) {
                showToast(result.message || 'Unable to start session.', 'error');
                return;
            }
            deck = shuffle(result.cards || []);
            preloadedAudioUrls.clear();
            shell.dataset.ttsEnabled = result.tts_enabled ? '1' : '0';
            currentIndex = 0;
            totalAtStart = deck.length;
            completedThisSession = 0;
            if (deck.length === 0) {
                emptyState.classList.remove('d-none');
                cardPanel.classList.add('d-none');
                setControls(false);
                updateStats();
                return;
            }
            setControls(true);
            displayCard();
        } catch (error) {
            showToast('Unable to start session. Check your connection and try again.', 'error');
        } finally {
            setStartLoading(false);
            if (active) startBtn.disabled = true;
        }
    }

    function stopSession() {
        deck = [];
        currentIndex = 0;
        totalAtStart = 0;
        completedThisSession = 0;
        currentCard = null;
        preloadedAudioUrls.clear();
        cardPanel.classList.add('d-none');
        emptyState.classList.add('d-none');
        setControls(false);
        updateStats();
    }

    function nextCard() {
        if (!active || currentIndex >= deck.length - 1) return;
        currentIndex += 1;
        displayCard();
    }

    function previousCard() {
        if (!active || currentIndex <= 0) return;
        currentIndex -= 1;
        displayCard();
    }

    async function completeCurrentCard() {
        if (!currentCard) return;
        const result = await apiPost('api/mark_completed.php', { id: currentCard.id });
        showToast(result.message || 'Card completed.', result.success ? 'success' : 'error');
        if (!result.success) {
            completeCheck.checked = false;
            return;
        }
        deck.splice(currentIndex, 1);
        completedThisSession += 1;
        if (currentIndex >= deck.length) currentIndex = deck.length;
        displayCard();
    }

    async function speakCurrentCard() {
        if (!currentCard) return;
        const selectedCard = currentCard;
        const original = speakBtn.innerHTML;
        let audioUrl = preloadedAudioUrls.get(selectedCard.id) || null;

        if (!audioUrl && selectedCard.pronunciation_error) {
            showToast(selectedCard.pronunciation_error, 'error');
            return;
        }

        if (audioUrl) {
            new Audio(audioUrl).play().then(() => {
                apiPost('api/pronounce.php', { id: selectedCard.id, record_playback: '1' });
            }).catch(() => showToast('Browser blocked audio playback.', 'warning'));
            return;
        }

        speakBtn.disabled = true;
        speakBtn.innerHTML = '<span class="spinner-border spinner-border-sm" aria-hidden="true"></span>';
        const result = await apiPost('api/pronounce.php', { id: selectedCard.id, text: selectedCard.french_text });
        speakBtn.disabled = false;
        speakBtn.innerHTML = original;
        if (!result.success) {
            selectedCard.pronunciation_error = result.message || 'TTS failed.';
            showToast(result.message || 'TTS failed.', 'error');
            return;
        }
        selectedCard.pronunciation_error = '';
        preloadedAudioUrls.set(selectedCard.id, result.audio_url);
        new Audio(result.audio_url).play().catch(() => showToast('Browser blocked audio playback.', 'warning'));
    }

    startBtn?.addEventListener('click', startSession);
    stopBtn?.addEventListener('click', stopSession);
    nextBtn?.addEventListener('click', nextCard);
    previousArrowBtn?.addEventListener('click', previousCard);
    nextArrowBtn?.addEventListener('click', nextCard);
    revealBtn?.addEventListener('click', () => englishText.classList.remove('d-none'));
    completeCheck?.addEventListener('change', () => { if (completeCheck.checked) completeCurrentCard(); });
    speakBtn?.addEventListener('click', speakCurrentCard);
    document.getElementById('resetCompletedFromEmpty')?.addEventListener('click', async () => {
        const result = await apiPost('api/reset_completed.php');
        showToast(result.message || 'Completed cards reset.', result.success ? 'success' : 'error');
        if (result.success) startSession();
    });

    updateStats();
}());
