import { ref } from 'vue'

export function usePullToRefresh(onRefresh) {
    const pullHeight = ref(0)
    const startY = ref(0)
    const isPulling = ref(false)

    const startX = ref(0) // Add startX ref

    const handleTouchStart = (e) => {
        if (window.scrollY === 0) {
            startY.value = e.touches[0].clientY
            startX.value = e.touches[0].clientX // Store startX
            isPulling.value = true
        }
    }

    const handleTouchMove = (e) => {
        if (!isPulling.value) return

        const y = e.touches[0].clientY
        const x = e.touches[0].clientX
        const diffY = y - startY.value

        // If horizontal scroll is detected, ignore pull-to-refresh
        // We track startX to determine angle, but for simplicity:
        // If user hasn't moved Y much but moved X, cancel.
        // Better: We need startX.

        // Let's rely on the fact that if it's a scrollable element, we shouldn't prevent default unless it's vertical at top.
        // But here we are just setting `pullHeight`.

        // Update: We need to store startX to detect horizontal intent

        if (diffY > 0 && diffY < 200) {
            // Logic to check if vertical pull is dominant is missing in original.
            // Adding logic:
            const diffX = Math.abs(x - startX.value)
            if (diffX > diffY) {
                isPulling.value = false // Cancel if horizontal swipe
                return
            }
            pullHeight.value = diffY
        }
    }

    const handleTouchEnd = () => {
        if (pullHeight.value > 60) { // Threshold to trigger refresh
            if (onRefresh) onRefresh()
        }
        isPulling.value = false
        // Animate back nicely? For now just reset.
        // In a real app we might want to keep it open while loading, 
        // but the simple version resets immediately and shows a loading state elsewhere.
        pullHeight.value = 0
    }

    return {
        pullHeight,
        isPulling,
        handleTouchStart,
        handleTouchMove,
        handleTouchEnd
    }
}
