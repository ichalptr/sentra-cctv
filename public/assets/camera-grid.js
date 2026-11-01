export function cameraGridPage(total, columns, requestedPage = 0) {
    const capacity = columns * columns;
    const pageCount = Math.max(1, Math.ceil(total / capacity));
    const page = Math.max(0, Math.min(requestedPage, pageCount - 1));
    const start = page * capacity;
    const end = Math.min(total, start + capacity);
    return { capacity, pageCount, page, start, end, visibleCount: end - start };
}
