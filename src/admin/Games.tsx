import { Button, Checkbox, http, Input, toast } from '@pterodactyl/sdk';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { ChevronDown, ChevronUp, GripVertical } from 'lucide-react';
import { useState } from 'react';
import { ADMIN, get, why, type Size, type Three } from '../api';
import { Ask, Dot, Empty, Field, Pending, Quiet, Wrong } from '../parts';
import { useWords } from '../words';
import GameCard from './GameCard';

export interface Port {
    name: string;
    env: string | null;
    offset: number | null;
}
export interface Plan {
    name: string;
    cron: string[];
    online: boolean;
    tasks: { action: 'command' | 'power' | 'backup'; payload: string; offset: number }[];
}
export interface Rules {
    least: Three;
    most: Three;
    start: Size;
    swap: number;
    values: Record<string, string>;
    free: string[];
    images: string[];
    startup: string | null;
    ports: Port[];
    range: string;
    nodes: number[];
    schedules: Plan[];
    templates: boolean;
}
export interface Item {
    id: number;
    egg_id: number;
    egg: string | null;
    name: string;
    text: string;
    group: string | null;
    shown: boolean;
    picture: string | null;
    picture_url: string | null;
    scene: string | null;
    version: number;
    rules: Rules;
    files: { state: 'packing' | 'ready' | 'failed'; bytes: number; at: number; from?: string } | null;
    servers: number;
    guess: string[];
}
export interface Group {
    id: string;
    name: string;
}
export interface Store {
    games: Item[];
    groups: Group[];
    eggs: { id: number; name: string }[];
    nodes: { id: number; name: string }[];
    templates: boolean;
    subdomains: boolean;
}
export const gamesQuery = { queryKey: ['creat-admin', 'games'], queryFn: () => get<Store>(`${ADMIN}/games`) };

type Held = { kind: 'game'; id: number } | { kind: 'group'; id: string };

export default function Games() {
    const { t, much } = useWords();
    const client = useQueryClient();
    const { data, error, refetch } = useQuery({ ...gamesQuery, refetchInterval: ({ state }) => (state.data?.games.some((one) => one.files?.state === 'packing') ? 3000 : false) });
    const [card, setCard] = useState<number | 'new' | null>(null);
    const [copy, setCopy] = useState(false);
    const [group, setGroup] = useState<Group | 'new' | null>(null);
    const [held, setHeld] = useState<Held | null>(null);
    const [over, setOver] = useState<string | null>(null);
    if (!data) return <Pending error={error} again={() => void refetch()} />;

    /** Shown at once, and put back if the panel says no. */
    const save = async (groups: Group[], games: Item[]) => {
        const before = client.getQueryData<Store>(gamesQuery.queryKey);
        client.setQueryData(gamesQuery.queryKey, { ...data, groups, games });
        try {
            await http.put(`${ADMIN}/games`, { groups, games: games.map((one) => ({ id: one.id, group: one.group })) });
            void client.invalidateQueries({ queryKey: ['creat'] });
        } catch (cause) {
            client.setQueryData(gamesQuery.queryKey, before);
            toast.error(why(cause));
        }
    };
    const sections: (Group | null)[] = [...data.groups, null];
    const inside = (id: string | null) => data.games.filter((one) => (id === null ? !data.groups.some((two) => two.id === one.group) : one.group === id));
    /** Before another game, or at the end of a group. */
    const put = (id: number, to: string | null, before: number | null) => {
        const moved = data.games.find((one) => one.id === id)!;
        const order = sections.flatMap((one) => inside(one?.id ?? null).filter((two) => two.id !== id));
        const next = { ...moved, group: to };
        const last = order.filter((one) => (to === null ? !data.groups.some((two) => two.id === one.group) : one.group === to)).at(-1);
        const at = before !== null ? order.findIndex((one) => one.id === before) : last ? order.indexOf(last) + 1 : order.length;
        order.splice(at, 0, next);
        void save(data.groups, order);
    };
    const step = (one: Item, by: 1 | -1) => {
        const own = inside(data.groups.some((two) => two.id === one.group) ? one.group : null);
        const at = own.findIndex((two) => two.id === one.id);
        const place = sections.findIndex((two) => (two?.id ?? null) === (data.groups.some((three) => three.id === one.group) ? one.group : null));
        // At the edge of a group it goes on into the next one.
        if (own[at + by]) return by === 1 ? put(one.id, one.group, own[at + 2]?.id ?? null) : put(one.id, one.group, own[at - 1]!.id);
        const next = sections[place + by];
        if (next === undefined) return;
        put(one.id, next?.id ?? null, by === 1 ? (inside(next?.id ?? null)[0]?.id ?? null) : null);
    };
    const move = (id: string, by: 1 | -1) => {
        const next = [...data.groups];
        const at = next.findIndex((one) => one.id === id);
        if (!next[at + by]) return;
        [next[at], next[at + by]] = [next[at + by]!, next[at]!];
        void save(next, data.games);
    };
    const drop = (to: string | null, before: number | null) => {
        if (held?.kind === 'game' && held.id !== before) put(held.id, to, before);
        if (held?.kind === 'group' && to !== null && held.id !== to) {
            const next = data.groups.filter((one) => one.id !== held.id);
            next.splice(data.groups.findIndex((one) => one.id === to), 0, data.groups.find((one) => one.id === held.id)!);
            void save(next, data.games);
        }
        setHeld(null);
        setOver(null);
    };
    const target = (key: string, to: string | null, before: number | null) => ({
        'data-over': over === key || undefined,
        onDragOver: (event: React.DragEvent) => {
            if (!held) return;
            event.preventDefault();
            event.stopPropagation();
            if (over !== key) setOver(key);
        },
        onDrop: (event: React.DragEvent) => {
            event.preventDefault();
            event.stopPropagation();
            drop(to, before);
        },
    });
    const grip = (what: Held) => ({
        draggable: true,
        onDragStart: (event: React.DragEvent) => {
            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setData('text/plain', String(what.id));
            const row = event.currentTarget.closest('.creat-row');
            if (row) event.dataTransfer.setDragImage(row, 20, 20);
            setHeld(what);
        },
        onDragEnd: () => {
            setHeld(null);
            setOver(null);
        },
    });
    const arrows = (name: string, by: (way: 1 | -1) => void, first: boolean, last: boolean) => (
        <span className='creat-grip'>
            <button type='button' disabled={first} aria-label={t('games.up', { name })} onClick={() => by(-1)}>
                <ChevronUp aria-hidden size={18} />
            </button>
            <button type='button' disabled={last} aria-label={t('games.down', { name })} onClick={() => by(1)}>
                <ChevronDown aria-hidden size={18} />
            </button>
        </span>
    );
    const flat = sections.flatMap((one) => inside(one?.id ?? null));
    return (
        <>
            <div className='creat-line'>
                <Quiet>{t('games.about')}</Quiet>
                <div className='creat-buttons'>
                    <Button isSecondary onClick={() => setGroup('new')}>
                        {t('games.new_group')}
                    </Button>
                    <Button isSecondary onClick={() => setCopy(true)}>
                        {t('games.copy')}
                    </Button>
                    <Button onClick={() => setCard('new')}>{t('games.new')}</Button>
                </div>
            </div>
            {data.games.length === 0 && data.groups.length === 0 ? (
                <Empty title={t('games.none')}>
                    <Quiet>{t('games.none_text')}</Quiet>
                </Empty>
            ) : (
                sections.map((section, place) => {
                    const own = inside(section?.id ?? null);
                    if (!section && own.length === 0 && !held) return null;
                    return (
                        <section key={section?.id ?? ''} className='creat-list' {...target(`group:${section?.id ?? ''}`, section?.id ?? null, null)}>
                            {data.groups.length > 0 && (
                                <div className='creat-row creat-short creat-head'>
                                    {section ? (
                                        <>
                                            <span className='creat-state'>
                                                <span className='creat-hold' {...grip({ kind: 'group', id: section.id })}>
                                                    <GripVertical aria-hidden size={18} />
                                                </span>
                                                <button type='button' className='creat-link creat-strong' onClick={() => setGroup(section)}>
                                                    <bdi>{section.name}</bdi>
                                                </button>
                                            </span>
                                            {arrows(section.name, (by) => move(section.id, by), place === 0, place === data.groups.length - 1)}
                                        </>
                                    ) : (
                                        <span className='creat-quiet'>{t('games.without')}</span>
                                    )}
                                </div>
                            )}
                            {own.length === 0 && <p className='creat-row creat-short creat-quiet'>{t('games.empty')}</p>}
                            {own.map((one) => (
                                <div key={one.id} className='creat-row' {...target(`game:${one.id}`, section?.id ?? null, one.id)}>
                                    <span className='creat-state'>
                                        <span className='creat-hold' {...grip({ kind: 'game', id: one.id })}>
                                            <GripVertical aria-hidden size={18} />
                                        </span>
                                        <Dot tone={one.shown && one.egg ? 'good' : 'quiet'} />
                                        <span>
                                            <button type='button' className='creat-link' onClick={() => setCard(one.id)}>
                                                <bdi className='creat-strong'>{one.name}</bdi>
                                            </button>
                                            <span className='creat-quiet creat-block creat-bits'>
                                                {!one.egg && <span>{t('games.no_egg')}</span>}
                                                {!one.shown && <span>{t('games.hidden')}</span>}
                                                <span>{t('games.sizes', { least: much('memory', one.rules.least.memory), most: much('memory', one.rules.most.memory) })}</span>
                                                {one.servers > 0 && <span>{t('games.servers', { count: one.servers })}</span>}
                                                {one.files && <span>{t(`games.files_${one.files.state}`, { much: much('disk', Math.max(1, Math.round(one.files.bytes / 1_048_576))) })}</span>}
                                            </span>
                                        </span>
                                    </span>
                                    {arrows(one.name, (by) => step(one, by), flat[0]?.id === one.id && place === 0, flat[flat.length - 1]?.id === one.id && !section)}
                                    <Button isSecondary onClick={() => setCard(one.id)}>
                                        {t('change')}
                                    </Button>
                                </div>
                            ))}
                        </section>
                    );
                })
            )}
            {card !== null && <GameCard item={card === 'new' ? null : (data.games.find((one) => one.id === card) ?? null)} store={data} onClose={() => setCard(null)} />}
            {copy && (
                <Copy
                    onClose={() => setCopy(false)}
                    onDone={(id) => {
                        setCopy(false);
                        setCard(id);
                    }}
                />
            )}
            {group !== null && (
                <GroupCard
                    group={group === 'new' ? null : group}
                    onClose={() => setGroup(null)}
                    onSave={(name) => {
                        void save(group === 'new' ? [...data.groups, { id: crypto.getRandomValues(new Uint32Array(2)).join('').slice(0, 16), name }] : data.groups.map((one) => (one.id === group.id ? { ...one, name } : one)), data.games);
                        setGroup(null);
                    }}
                    onDrop={() => {
                        const id = (group as Group).id;
                        void save(data.groups.filter((one) => one.id !== id), data.games.map((one) => (one.group === id ? { ...one, group: null } : one)));
                        setGroup(null);
                    }}
                />
            )}
        </>
    );
}

function GroupCard({ group, onClose, onSave, onDrop }: { group: Group | null; onClose: () => void; onSave: (name: string) => void; onDrop: () => void }) {
    const { t } = useWords();
    const [name, setName] = useState(group?.name ?? '');
    return (
        <Ask
            title={t(group ? 'games.group' : 'games.new_group')}
            onClose={onClose}
            footer={
                <>
                    <Button.Text onClick={onClose}>{t('cancel')}</Button.Text>
                    {group && (
                        <Button isSecondary onClick={onDrop}>
                            {t('games.group_drop')}
                        </Button>
                    )}
                    <Button disabled={!name.trim()} onClick={() => onSave(name.trim())}>
                        {t('save')}
                    </Button>
                </>
            }
        >
            <Field label={t('games.group_name')} help={group ? t('games.group_help') : undefined}>
                {(id) => <Input id={id} maxLength={40} autoFocus autoComplete='off' value={name} onChange={(event) => setName(event.target.value)} />}
            </Field>
        </Ask>
    );
}

/** One server by name, as the pattern of a game. */
export function FindServer({ chosen, onFind }: { chosen: { id: string; name: string } | null; onFind: (one: { id: string; name: string }) => void }) {
    const { t } = useWords();
    const [what, setWhat] = useState('');
    const { data, error, refetch } = useQuery({ queryKey: ['creat-admin', 'servers', what.trim()], queryFn: () => get<{ servers: { id: string; name: string; egg: string; user: string }[] }>(`${ADMIN}/servers`, { what: what.trim() }), staleTime: 30_000 });
    return (
        <>
            <Field label={t('copy.server')}>{(id) => <Input id={id} type='search' autoComplete='off' placeholder={t('copy.search')} value={what} onChange={(event) => setWhat(event.target.value)} />}</Field>
            {!data ? (
                <Pending error={error} again={() => void refetch()} />
            ) : (
                <ul className='creat-list creat-scroll'>
                    {data.servers.map((one) => (
                        <li key={one.id}>
                            <button type='button' className='creat-row creat-short' aria-pressed={chosen?.id === one.id} onClick={() => onFind(one)}>
                                <span>
                                    <bdi className='creat-strong'>{one.name}</bdi>
                                    <span className='creat-quiet creat-block'>
                                        <bdi>{one.egg}</bdi>
                                    </span>
                                </span>
                            </button>
                        </li>
                    ))}
                    {data.servers.length === 0 && <li className='creat-row creat-short'>{t('copy.none')}</li>}
                </ul>
            )}
        </>
    );
}

function Copy({ onClose, onDone }: { onClose: () => void; onDone: (id: number) => void }) {
    const { t } = useWords();
    const client = useQueryClient();
    const [server, setServer] = useState<{ id: string; name: string } | null>(null);
    const [files, setFiles] = useState(false);
    const [busy, setBusy] = useState(false);
    const [trouble, setTrouble] = useState('');
    const go = async () => {
        setBusy(true);
        setTrouble('');
        try {
            const { data } = await http.post<{ game: Item }>(`${ADMIN}/copy`, { server: server!.id, files });
            await client.invalidateQueries({ queryKey: gamesQuery.queryKey });
            onDone(data.game.id);
        } catch (error) {
            setTrouble(why(error));
            setBusy(false);
        }
    };
    return (
        <Ask
            title={t('games.copy')}
            busy={busy}
            kept
            onClose={onClose}
            footer={
                <>
                    <Button.Text onClick={onClose}>{t('cancel')}</Button.Text>
                    <Button isLoading={busy} disabled={!server} onClick={() => void go()}>
                        {t('copy.go')}
                    </Button>
                </>
            }
        >
            <Quiet>{t('copy.about')}</Quiet>
            <FindServer chosen={server} onFind={setServer} />
            <label className='creat-tick'>
                <Checkbox checked={files} onChange={(yes) => setFiles(!!yes)} />
                <span>
                    {t('copy.files')}
                    <span className='creat-quiet creat-block'>{t('copy.files_text')}</span>
                </span>
            </label>
            <Wrong>{trouble}</Wrong>
        </Ask>
    );
}
