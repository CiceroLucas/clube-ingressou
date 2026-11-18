export async function api<T = { message: string }>(path: string, method = 'GET', body?: unknown): Promise<T> {
    const response = await fetch(`/api${path}`, {
        method,
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '' },
        body: body === undefined ? undefined : JSON.stringify(body),
    });
    const data = await response.json();
    if (data.csrf_token) {
        const meta = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]');
        if (meta) meta.content = data.csrf_token;
    }
    if (!response.ok) {
        const error = Object.values(data.errors ?? {}).flat()[0];
        throw new Error(String(error ?? data.message ?? 'Não foi possível concluir. Tente novamente.'));
    }
    return data as T;
}

export const money = (value: number) => new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(value / 100);
export const date = (value: string, options: Intl.DateTimeFormatOptions = { day: '2-digit', month: 'short' }) => new Date(value).toLocaleDateString('pt-BR', { timeZone: 'America/Sao_Paulo', ...options });
export const time = (value: string) => new Date(value).toLocaleTimeString('pt-BR', { timeZone: 'America/Sao_Paulo', hour: '2-digit', minute: '2-digit' });
