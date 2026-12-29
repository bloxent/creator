import { http, httpErrorToHuman } from '@pterodactyl/sdk';

export const PEOPLE = '/api/client/extensions/creator';
export const ADMIN = '/api/admin/extensions/creator';
export const SERVER = (id: string) => `/api/client/servers/${id}/extensions/creator`;

export type What = 'memory' | 'cpu' | 'disk' | 'servers' | 'databases' | 'backups' | 'ports';
export type Size = Record<Exclude<What, 'servers'>, number>;
export type Three = Record<'memory' | 'cpu' | 'disk', number>;
export const THREE = ['memory', 'cpu', 'disk'] as const;
export const EXTRAS = ['databases', 'backups', 'ports'] as const;
export const AMOUNTS = ['memory', 'cpu', 'disk', 'servers', 'databases', 'backups', 'ports'] as const;
export type Limits = Record<What, number | null>;
export type Kind = 'person' | 'role' | 'new' | 'all';
export type Mode = 'strict' | 'running';

export interface Share {
    limits: Limits;
    runs: { memory: number | null; cpu: number | null };
    all: Record<What, number>;
    on: { memory: number; cpu: number };
    has: boolean;
    why: { id: number; kind: Kind; name: string | null; state: 'counts' | 'behind' | 'over'; ends_at: number | null }[];
    until: number | null;
    ended: { at: number | null; after: 'keep' | 'stop' | 'delete'; deletes: number | null } | null;
}
export interface Mine {
    id: string;
    made: number | null;
    name: string;
    game: string | null;
    scene: string | null;
    guess: string[];
    size: Size;
    runs: boolean;
    status: string | null;
    own: boolean;
    step: string | null;
    problem: string | null;
    address: string | null;
    held: { word: string; message: string; at: number } | null;
    moving: boolean;
    switch: boolean;
    start: boolean;
}
export interface Wish {
    id: number;
    name: string;
    game: string;
    status: string;
    size: Size;
    problem: string | null;
    note: string | null;
    scene: string | null;
    guess: string[];
    server: string | null;
    at: number;
}
export interface FormField {
    env: string;
    name: string;
    help: string;
    value: string;
    kind: 'text' | 'number' | 'switch' | 'truth' | 'choice';
    options?: string[];
    needed: boolean;
}
export interface Game {
    id: number;
    version: number;
    name: string;
    text: string;
    group: string | null;
    picture: string | null;
    scene: string | null;
    guess: string[];
    least: Three;
    most: Three;
    start: Size;
    fields: FormField[];
    images: { image: string; name: string }[];
    ports: number;
    files: boolean;
    templates: boolean;
}
export interface Front {
    open: boolean;
    mode: Mode;
    approve: boolean;
    text: string;
    resize: boolean;
    delete: boolean;
    share: Share;
    servers: Mine[];
    wishes: Wish[];
    groups: { id: string; name: string }[];
    games: Game[];
}
export interface Room {
    fits: boolean;
    word: string | null;
    message: string | null;
    memory: number;
    cpu: number;
    servers: { id: string; name: string | null; memory: number; cpu: number; can: boolean }[];
}

/** What went wrong, as a sentence: our own, or the panel's. */
export function why(error: unknown): string {
    const said = (error as { response?: { data?: { message?: unknown; word?: unknown } } } | null)?.response?.data;
    return typeof said?.word === 'string' && typeof said.message === 'string' ? said.message : httpErrorToHuman(error);
}
export const wordOf = (error: unknown) => (error as { response?: { data?: { word?: string } } } | null)?.response?.data?.word;
export const get = async <T,>(path: string, params?: Record<string, string | number>) => (await http.get<T>(path, { params })).data;
export const key = () => [...crypto.getRandomValues(new Uint8Array(16))].map((byte) => byte.toString(16).padStart(2, '0')).join('');

export const frontQuery = { queryKey: ['creat', 'front'], queryFn: () => get<Front>(PEOPLE) };
/** The state of each server, as its node says it. null: nobody knows. */
export const statesQuery = { queryKey: ['creat', 'states'], queryFn: async () => (await get<{ states: Record<string, string | null> }>(`${PEOPLE}/states`)).states };

/** Has it come to a stop? Everything before that is looked at every few seconds. */
export const goesOn = (front: Front | undefined) => !!front && (front.wishes.some((one) => one.status === 'making') || front.servers.some((one) => one.step !== null || one.moving));
