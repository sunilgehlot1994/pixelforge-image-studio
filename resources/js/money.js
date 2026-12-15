export function formatDecimal(value) {
    if (value === null || value === undefined || value === '') return '—';
    const text = String(value);
    return text.includes('.') ? text.replace(/0+$/, '').replace(/\.$/, '') : text;
}

export function formatUsd(value) {
    const amount = formatDecimal(value);
    return amount === '—' ? amount : `$${amount}`;
}
