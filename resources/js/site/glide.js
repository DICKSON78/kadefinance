/**
 * A mouse wheel moves the page in jumps, and the story would jump with it. This turns each notch into a glide.
 * Touch, touchpads, keys, zoom and boxes that scroll by themselves are left to the browser.
 */
export default function glide() {
    let [goal, isMoving, last] = [scrollY, false, 0];
    const move = now => {
        const step = Math.min(0.05, (now - last) / 1000);
        last = now;
        const gap = goal - scrollY;
        if (Math.abs(gap) < 1.2) { isMoving = false; return; }
        // At least one whole pixel, or a slow end would never arrive.
        const way = gap * (1 - Math.exp(-step * 8.5));
        scrollTo({ top: scrollY + (Math.abs(way) < 1 ? Math.sign(gap) : way), behavior: 'instant' });
        requestAnimationFrame(move);
    };
    addEventListener('wheel', event => {
        const pixels = event.deltaMode === 1 ? event.deltaY * 34 : event.deltaMode === 2 ? event.deltaY * innerHeight : event.deltaY;
        if (event.ctrlKey || event.shiftKey || event.defaultPrevented || Math.abs(pixels) < 40 || Math.abs(event.deltaX) > Math.abs(event.deltaY)) { isMoving = false; return; }
        event.preventDefault();
        const end = document.documentElement.scrollHeight - innerHeight;
        goal = Math.min(end, Math.max(0, (isMoving ? goal : scrollY) + pixels * 1.15));
        if (! isMoving) { isMoving = true; last = performance.now(); requestAnimationFrame(move); }
    }, { passive: false });
    ['keydown', 'pointerdown', 'touchstart'].forEach(kind => addEventListener(kind, () => { isMoving = false; }, { passive: true }));
}
