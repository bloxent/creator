import { Button, Checkbox, http, Input, NumberInput, Select, Switch, TextArea, toast } from '@pterodactyl/sdk';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Trash2 } from 'lucide-react';
import { useRef, useState } from 'react';
import { ADMIN, EXTRAS, get, THREE, why, type FormField } from '../api';
import { Ask, Field, Much, Pending, Quiet, Wrong, Heard } from '../parts';
import { useWords } from '../words';
import { World } from '../World';
import { scenes, type Scene } from '../world/draw';
import { anyOf, guess } from '../world/pick';
import { FindServer, gamesQuery, type Item, type Plan, type Rules, type Store } from './Games';

interface Egg {
    id: number;
    name: string;
    startup: string;
    images: string[];
    labels: string[];
    variables: (FormField & { editable: boolean })[];
}
const RULES: Rules = { least: { memory: 1024, cpu: 50, disk: 2048 }, most: { memory: 8192, cpu: 400, disk: 20_480 }, start: { memory: 2048, cpu: 100, disk: 5120, databases: 0, backups: 1, ports: 0 }, swap: 0, values: {}, free: [], images: [], startup: null, ports: [], range: '', nodes: [], schedules: [], templates: true };
const parts = ['game', 'size', 'values', 'ports', 'plans', 'files'] as const;

/** One game with everything people can choose of it, and everything they cannot. */
export default function GameCard({ item, store, onClose }: { item: Item | null; store: Store; onClose: () => void }) {
    const { t, moment, much } = useWords();
    const client = useQueryClient();
    const [part, setPart] = useState<(typeof parts)[number]>('game');
    const [now, setNow] = useState(() => (item ? { ...item, rules: { ...item.rules, values: { ...item.rules.values } } } : { egg_id: store.eggs[0]?.id ?? 0, name: '', text: '', group: null as string | null, shown: true, picture: null as string | null, picture_url: null as string | null, scene: null as string | null, rules: RULES, guess: [] as string[], version: 0 }));
    const [busy, setBusy] = useState('');
    const [trouble, setTrouble] = useState('');
    const [ending, setEnding] = useState(false);
    const [again, setAgain] = useState<{ id: string; name: string } | null>(null);
    const [finding, setFinding] = useState(false);
    const file = useRef<HTMLInputElement>(null);
    const egg = useQuery({ queryKey: ['creat-admin', 'egg', now.egg_id], enabled: now.egg_id > 0, queryFn: () => get<Egg>(`${ADMIN}/eggs/${now.egg_id}`), staleTime: 60_000 });
    const set = (some: Partial<typeof now>) => setNow((before) => ({ ...before, ...some }));
    const rule = (some: Partial<Rules>) => setNow((before) => ({ ...before, rules: { ...before.rules, ...some } }));
    const rules = now.rules;
    const name = now.name || (store.eggs.find((one) => one.id === now.egg_id)?.name ?? '');
    const look: Scene = (now.scene as Scene | null) ?? guess([name, ...now.guess]) ?? anyOf(String(item?.id ?? name));
    const act = async (what: string, work: () => Promise<boolean>) => {
        setBusy(what);
        setTrouble('');
        try {
            const close = await work();
            void client.invalidateQueries({ queryKey: ['creat-admin'] });
            void client.invalidateQueries({ queryKey: ['creat'] });
            if (close) return onClose();
        } catch (error) {
            setTrouble(why(error));
        }
        setBusy('');
    };
    const wrong = THREE.some((what) => rules.least[what] === null || rules.start[what] === null || rules.most[what] === null);
    const save = () =>
        act('save', async () => {
            const body = { egg_id: now.egg_id, name: name.trim(), text: now.text.trim(), group: now.group, shown: now.shown, picture: now.picture, scene: now.scene, version: now.version, rules };
            await (item ? http.put(`${ADMIN}/games/${item.id}`, body) : http.post(`${ADMIN}/games`, body));
            toast.success(t('saved'));
            return true;
        });
    const upload = (picked: File) =>
        act('picture', async () => {
            const form = new FormData();
            form.append('file', picked);
            const { data } = await http.post<{ id: string; url: string }>(`${ADMIN}/pictures`, form);
            set({ picture: data.id, picture_url: data.url });
            return false;
        });
    const pack = (server: string | null) =>
        act('files', async () => {
            await http.put(`${ADMIN}/games/${item!.id}/files`, { server });
            await client.invalidateQueries({ queryKey: gamesQuery.queryKey });
            setFinding(false);
            return false;
        });
    if (ending) {
        return (
            <Ask
                title={t('game.remove')}
                busy={busy !== ''}
                onClose={onClose}
                footer={
                    <>
                        <Button.Text onClick={() => setEnding(false)}>{t('back')}</Button.Text>
                        <Button.Danger
                            isLoading={busy === 'drop'}
                            onClick={() =>
                                void act('drop', async () => {
                                    await http.delete(`${ADMIN}/games/${item!.id}`);
                                    return true;
                                })
                            }
                        >
                            {t('game.remove')}
                        </Button.Danger>
                    </>
                }
            >
                <p>{t('game.remove_text')}</p>
                <Wrong>{trouble}</Wrong>
            </Ask>
        );
    }
    const files = store.games.find((one) => one.id === item?.id)?.files ?? null;
    return (
        <Ask
            wide
            title={item ? item.name : t('games.new')}
            busy={busy !== ''}
            onClose={onClose}
            footer={
                <>
                    <Button.Text onClick={onClose}>{t('cancel')}</Button.Text>
                    <Button isLoading={busy === 'save'} disabled={!name.trim() || !now.egg_id || wrong} onClick={() => void save()}>
                        {t('save')}
                    </Button>
                </>
            }
        >
            <div className='creat-buttons creat-groups'>
                {parts.filter((one) => one !== 'files' || item).map((one) => (
                    <button key={one} type='button' className='creat-group' aria-pressed={part === one} onClick={() => setPart(one)}>
                        {t(`game.part_${one}`)}
                    </button>
                ))}
            </div>
            {part === 'game' && (
                <>
                    {now.picture_url ? <img className='creat-picture' src={now.picture_url} alt='' /> : <World scene={look} seed={String(item?.id ?? name)} size={rules.start} most={rules.most} />}
                    <Field label={t('game.egg')} help={item && item.servers > 0 ? t('game.egg_help') : undefined}>
                        {(id) => <Select id={id} value={now.egg_id} options={store.eggs.map((one) => ({ value: one.id, label: one.name }))} onChange={(value) => setNow((before) => ({ ...before, egg_id: Number(value), rules: { ...before.rules, values: {}, free: [], images: [], startup: null, ports: before.rules.ports.map((port) => ({ ...port, env: null })) } }))} />}
                    </Field>
                    <Field label={t('game.name')}>{(id) => <Input id={id} maxLength={60} autoComplete='off' placeholder={name} value={now.name} onChange={(event) => set({ name: event.target.value })} />}</Field>
                    <Field label={t('game.text')} help={t('game.text_help')}>
                        {(id) => <TextArea id={id} rows={2} maxLength={300} value={now.text} onChange={(event) => set({ text: event.target.value })} />}
                    </Field>
                    {store.groups.length > 0 && <Field label={t('game.group')}>{(id) => <Select id={id} value={now.group ?? ''} options={[{ value: '', label: t('games.without') }, ...store.groups.map((one) => ({ value: one.id, label: one.name }))]} onChange={(value) => set({ group: String(value) || null })} />}</Field>}
                    <Field label={t('game.scene')} help={t('game.scene_help')}>
                        {(id) => <Select id={id} value={now.scene ?? ''} options={[{ value: '', label: t('game.scene_auto') }, ...Object.keys(scenes).map((one) => ({ value: one, label: t(`scene.${one}`) }))]} onChange={(value) => set({ scene: String(value) || null })} />}
                    </Field>
                    <div className='creat-buttons'>
                        <input ref={file} type='file' hidden accept='image/png,image/jpeg,image/webp' onChange={(event) => {
                                const picked = event.target.files?.[0];
                                // The same file again has to count as a choice too.
                                event.target.value = '';
                                if (picked) void upload(picked);
                            }} />
                        <Button isSecondary isLoading={busy === 'picture'} onClick={() => file.current?.click()}>
                            {t('game.picture')}
                        </Button>
                        {now.picture && (
                            <Button isSecondary onClick={() => set({ picture: null, picture_url: null })}>
                                {t('game.picture_drop')}
                            </Button>
                        )}
                    </div>
                    <Switch checked={now.shown} onChange={(shown) => set({ shown })} label={t('game.shown')} description={t('game.shown_help')} controlPosition='end' />
                    {item && (
                        <Button isSecondary onClick={() => setEnding(true)}>
                            {t('game.remove')}
                        </Button>
                    )}
                </>
            )}
            {part === 'size' && (
                <>
                    <Quiet>{t('game.size_help')}</Quiet>
                    {THREE.map((what) => (
                        <fieldset key={what} className='creat-field'>
                            <legend className='creat-label'>{t(`what.${what}`)}</legend>
                            <div className='creat-fields' data-three>
                                {(['least', 'start', 'most'] as const).map((which) => (
                                    <Field key={which} label={t(`game.${which}`)}>
                                        {(id) => <Much id={id} what={what} value={rules[which][what]} onChange={(value) => rule({ [which]: { ...rules[which], [what]: value } })} />}
                                    </Field>
                                ))}
                            </div>
                        </fieldset>
                    ))}
                    <fieldset className='creat-field'>
                        <legend className='creat-label'>{t('game.extras')}</legend>
                        <div className='creat-fields' data-three>
                            {EXTRAS.map((what) => (
                                <Field key={what} label={t(`what.${what}`)}>
                                    {(id) => <NumberInput id={id} min={0} max={100} value={rules.start[what]} onValueChange={(value) => rule({ start: { ...rules.start, [what]: value ?? 0 } })} />}
                                </Field>
                            ))}
                        </div>
                    </fieldset>
                    <Field label={t('game.swap')} help={t('game.swap_help')}>
                        {(id) => <NumberInput id={id} min={-1} value={rules.swap} onValueChange={(value) => rule({ swap: value ?? 0 })} />}
                    </Field>
                </>
            )}
            {part === 'values' &&
                (!egg.data ? (
                    <Pending error={egg.error} again={() => void egg.refetch()} />
                ) : (
                    <>
                        <Quiet>{t('game.values_help')}</Quiet>
                        {egg.data.variables.map((one) => (
                            <div key={one.env} className='creat-value'>
                                <Field label={one.name} help={<bdi dir='ltr'>{one.env}</bdi>}>
                                    {(id) => <Input id={id} dir='ltr' autoComplete='off' placeholder={one.value} value={rules.values[one.env] ?? ''} onChange={(event) => rule({ values: event.target.value === '' ? Object.fromEntries(Object.entries(rules.values).filter(([key]) => key !== one.env)) : { ...rules.values, [one.env]: event.target.value } })} />}
                                </Field>
                                <label className='creat-tick'>
                                    <Checkbox checked={rules.free.includes(one.env)} onChange={(yes) => rule({ free: yes ? [...rules.free, one.env] : rules.free.filter((other) => other !== one.env) })} />
                                    <span>{t('game.free')}</span>
                                </label>
                            </div>
                        ))}
                        {egg.data.variables.length === 0 && <Quiet>{t('game.no_values')}</Quiet>}
                        <fieldset className='creat-field'>
                            <legend className='creat-label'>{t('game.images')}</legend>
                            <Quiet>{t('game.images_help')}</Quiet>
                            {[...new Set([...egg.data.images, ...rules.images])].map((one) => (
                                <label key={one} className='creat-tick'>
                                    <Checkbox checked={rules.images.includes(one)} onChange={(yes) => rule({ images: yes ? [...rules.images, one] : rules.images.filter((other) => other !== one) })} />
                                    <span>
                                        {egg.data.labels[egg.data.images.indexOf(one)] ?? ''}
                                        <span className='creat-quiet creat-block'>
                                            <bdi dir='ltr'>{one}</bdi>
                                        </span>
                                    </span>
                                </label>
                            ))}
                        </fieldset>
                        <Field label={t('game.startup')} help={t('game.startup_help')}>
                            {(id) => <TextArea id={id} dir='ltr' rows={3} placeholder={egg.data.startup} value={rules.startup ?? ''} onChange={(event) => rule({ startup: event.target.value || null })} />}
                        </Field>
                    </>
                ))}
            {part === 'ports' && (
                <>
                    <Quiet>{t('game.ports_help')}</Quiet>
                    {rules.ports.map((one, at) => {
                        const change = (some: Partial<typeof one>) => rule({ ports: rules.ports.map((other, place) => (place === at ? { ...other, ...some } : other)) });
                        return (
                            <div key={at} className='creat-port'>
                                <Field label={t('game.port_name')}>{(id) => <Input id={id} maxLength={40} autoComplete='off' value={one.name} onChange={(event) => change({ name: event.target.value })} />}</Field>
                                <Field label={t('game.port_env')}>{(id) => <Select id={id} value={one.env ?? ''} options={[{ value: '', label: t('game.port_env_none') }, ...(egg.data?.variables ?? []).map((two) => ({ value: two.env, label: two.env }))]} onChange={(value) => change({ env: String(value) || null })} />}</Field>
                                <Field label={t('game.port_offset')}>{(id) => <Input id={id} dir='ltr' inputMode='numeric' autoComplete='off' placeholder={t('game.port_any')} defaultValue={one.offset ?? ''} onChange={(event) => change({ offset: /^-?\d{1,5}$/.test(event.target.value.trim()) && Number(event.target.value) !== 0 ? Number(event.target.value) : null })} />}</Field>
                                <span className='creat-grip'>
                                    <button type='button' aria-label={t('game.port_drop', { name: one.name })} onClick={() => rule({ ports: rules.ports.filter((_, place) => place !== at) })}>
                                        <Trash2 aria-hidden size={18} />
                                    </button>
                                </span>
                            </div>
                        );
                    })}
                    <Button isSecondary onClick={() => rule({ ports: [...rules.ports, { name: rules.ports.length === 0 ? 'Query' : rules.ports.length === 1 ? 'RCON' : `Port ${rules.ports.length + 2}`, env: null, offset: null }] })}>
                        {t('game.port_new')}
                    </Button>
                    <Field label={t('game.range')} help={t('game.range_help')}>
                        {(id) => <Input id={id} dir='ltr' autoComplete='off' placeholder='25565-25600' value={rules.range} onChange={(event) => rule({ range: event.target.value })} />}
                    </Field>
                    <fieldset className='creat-field'>
                        <legend className='creat-label'>{t('game.nodes')}</legend>
                        <Quiet>{t('game.nodes_help')}</Quiet>
                        <div className='creat-ticks'>
                            {store.nodes.map((one) => (
                                <label key={one.id} className='creat-tick'>
                                    <Checkbox checked={rules.nodes.includes(one.id)} onChange={(yes) => rule({ nodes: yes ? [...rules.nodes, one.id] : rules.nodes.filter((other) => other !== one.id) })} />
                                    <bdi>{one.name}</bdi>
                                </label>
                            ))}
                        </div>
                    </fieldset>
                </>
            )}
            {part === 'plans' && <Plans all={rules.schedules} onChange={(schedules) => rule({ schedules })} />}
            {part === 'files' && item && (
                <>
                    <Quiet>{t('game.files_help')}</Quiet>
                    <p>{files === null ? t('game.files_none') : t(`game.files_${files.state}`, { much: much('disk', Math.max(1, Math.round(files.bytes / 1_048_576))), from: files.from ?? '', at: moment(files.at) })}</p>
                    {finding && <FindServer chosen={again} onFind={setAgain} />}
                    <div className='creat-buttons'>
                        {finding ? (
                            <Button isLoading={busy === 'files'} disabled={!again} onClick={() => void pack(again!.id)}>
                                {t('game.files_take')}
                            </Button>
                        ) : (
                            <Button isSecondary disabled={files?.state === 'packing'} onClick={() => setFinding(true)}>
                                {t(files ? 'game.files_again' : 'game.files_from')}
                            </Button>
                        )}
                        {files && files.state !== 'packing' && (
                            <Button isSecondary isLoading={busy === 'files'} onClick={() => void pack(null)}>
                                {t('game.files_drop')}
                            </Button>
                        )}
                    </div>
                    {store.templates && <Switch checked={rules.templates} onChange={(templates) => rule({ templates })} label={t('game.templates')} description={t('game.templates_help')} controlPosition='end' />}
                </>
            )}
            <Wrong>{trouble}</Wrong>
        </Ask>
    );
}

/** Schedules every new server of this game gets. */
function Plans({ all, onChange }: { all: Plan[]; onChange: (all: Plan[]) => void }) {
    const { t } = useWords();
    const change = (at: number, some: Partial<Plan>) => onChange(all.map((one, place) => (place === at ? { ...one, ...some } : one)));
    const task = (at: number, no: number, some: Partial<Plan['tasks'][number]>) => change(at, { tasks: all[at]!.tasks.map((one, place) => (place === no ? { ...one, ...some } : one)) });
    return (
        <>
            <Quiet>{t('plans.help')}</Quiet>
            {all.map((one, at) => (
                <div key={at} className='creat-plan'>
                    <div className='creat-line'>
                        <Field label={t('plans.name')}>{(id) => <Input id={id} maxLength={100} autoComplete='off' value={one.name} onChange={(event) => change(at, { name: event.target.value })} />}</Field>
                        <span className='creat-grip'>
                            <button type='button' aria-label={t('plans.drop', { name: one.name })} onClick={() => onChange(all.filter((_, place) => place !== at))}>
                                <Trash2 aria-hidden size={18} />
                            </button>
                        </span>
                    </div>
                    <Field label={t('plans.when')} help={t('plans.when_help')}>
                        {(id) => <Input id={id} dir='ltr' autoComplete='off' defaultValue={one.cron.join(' ')} onChange={(event) => change(at, { cron: event.target.value.trim().split(/\s+/) })} />}
                    </Field>
                    {one.tasks.map((two, no) => (
                        <div key={no} className='creat-task'>
                            <Heard label={t('plans.action')}>{(id) => <Select id={id} value={two.action} options={(['command', 'power', 'backup'] as const).map((value) => ({ value, label: t(`plans.${value}`) }))} onChange={(value) => task(at, no, { action: value as 'command', payload: value === 'power' ? 'restart' : '' })} />}</Heard>
                            {two.action === 'power' ? (
                                <Heard label={t('plans.power')}>{(id) => <Select id={id} value={two.payload} options={(['start', 'restart', 'stop', 'kill'] as const).map((value) => ({ value, label: t(`plans.${value}`) }))} onChange={(value) => task(at, no, { payload: String(value) })} />}</Heard>
                            ) : two.action === 'command' ? (
                                <Input dir='ltr' aria-label={t('plans.command')} maxLength={1000} value={two.payload} onChange={(event) => task(at, no, { payload: event.target.value })} />
                            ) : (
                                <span />
                            )}
                            <div className='creat-amount'>
                                <Heard label={t('plans.later')}>{(id) => <NumberInput id={id} min={0} max={900} value={two.offset} onValueChange={(value) => task(at, no, { offset: value ?? 0 })} />}</Heard>
                                <span>{t('plans.seconds')}</span>
                            </div>
                            <span className='creat-grip'>
                                <button type='button' disabled={one.tasks.length === 1} aria-label={t('plans.task_drop')} onClick={() => change(at, { tasks: one.tasks.filter((_, place) => place !== no) })}>
                                    <Trash2 aria-hidden size={18} />
                                </button>
                            </span>
                        </div>
                    ))}
                    <div className='creat-buttons'>
                        <Button isSecondary disabled={one.tasks.length >= 10} onClick={() => change(at, { tasks: [...one.tasks, { action: 'command', payload: '', offset: 0 }] })}>
                            {t('plans.task_new')}
                        </Button>
                    </div>
                    <Switch checked={one.online} onChange={(online) => change(at, { online })} label={t('plans.online')} />
                </div>
            ))}
            <Button isSecondary disabled={all.length >= 20} onClick={() => onChange([...all, { name: t('plans.first'), cron: ['0', '5', '*', '*', '*'], online: true, tasks: [{ action: 'power', payload: 'restart', offset: 0 }] }])}>
                {t('plans.new')}
            </Button>
        </>
    );
}
