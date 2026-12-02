// CONCEITO: o que a prévia do fichamento guarda no navegador, porque ainda não há servidor para
// isso. Os fichamentos feitos são contados por quadrado (o id do quadrado no mapa); as fases a
// mais são as concluídas de mentira por cima do progresso de verdade, para ver o mapa adiante.

const DONE_KEY = 'previa-fichamento-feitos';
const EXTRA_KEY = 'previa-fichamento-fases-a-mais';
export const DEFAULT_EXTRA = 14;

export function fichamentosDone(): Record<number, number> {
    try {
        const parsed = JSON.parse(localStorage.getItem(DONE_KEY) ?? '{}');
        return parsed && typeof parsed === 'object' ? parsed : {};
    } catch {
        return {};
    }
}

export function saveFichamentosDone(done: Record<number, number>): void {
    localStorage.setItem(DONE_KEY, JSON.stringify(done));
}

export function markFichamentoDone(groupId: number): void {
    const done = fichamentosDone();
    done[groupId] = (done[groupId] ?? 0) + 1;
    saveFichamentosDone(done);
}

export function resetFichamentos(): void {
    localStorage.removeItem(DONE_KEY);
}

export function extraPhasesSaved(): number {
    const saved = localStorage.getItem(EXTRA_KEY);
    return saved === null ? DEFAULT_EXTRA : Math.max(0, Number(saved) || 0);
}

export function saveExtraPhases(value: number): void {
    localStorage.setItem(EXTRA_KEY, String(Math.max(0, value)));
}
