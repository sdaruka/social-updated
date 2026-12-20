import { onMounted, onUnmounted } from 'vue';

/**
 * Composable to handle global Escape key presses.
 * @param {Function} onEscape - Callback function to run when Escape is pressed.
 */
export function useEscapeKey(onEscape) {
    const handleKeydown = (event) => {
        if (event.key === 'Escape' || event.keyCode === 27) {
            onEscape();
        }
    };

    onMounted(() => {
        window.addEventListener('keydown', handleKeydown);
    });

    onUnmounted(() => {
        window.removeEventListener('keydown', handleKeydown);
    });
}
