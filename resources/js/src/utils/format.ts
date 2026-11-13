export function formatShowTime(date: string, time?: string): string {
    if (!time) {
        // In case only a time or full datetime was passed
        return date.includes('T') || date.includes(' ')
            ? new Date(date).toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' })
            : date;
    }

    return new Date(`${date.slice(0, 10)}T${time}`).toLocaleTimeString([], {
        hour: 'numeric',
        minute: '2-digit',
    });
}

export function formatShowDate(value: string): string {
    const [year, month, day] = value.slice(0, 10).split('-').map(Number);

    return new Date(year, month - 1, day).toLocaleDateString();
}

export function formatCurrency(amount: number, currency = 'RWF'): string {
    return `${currency} ${amount.toLocaleString()}`;
}
