<script>
    (() => {
        const applyTheme = () => {
            const storedTheme = localStorage.getItem('theme');
            const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
            const isDark = storedTheme ? storedTheme === 'dark' : prefersDark;

            document.documentElement.classList.toggle('dark', isDark);
            document.documentElement.dataset.theme = isDark ? 'dark' : 'light';
        };

        window.__applyTheme = applyTheme;
        applyTheme();

        if (!window.__themeListenerRegistered) {
            window.__themeListenerRegistered = true;
            document.addEventListener('livewire:navigated', applyTheme);
        }
    })();
</script>
