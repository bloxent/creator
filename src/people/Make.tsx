import { Button, http, Input, NumberInput, Select, Switch } from '@pterodactyl/sdk';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { useEffect, useMemo, useRef, useState } from 'react';
import { EXTRAS, frontQuery, get, key, PEOPLE, THREE, why, wordOf, type FormField, type Front, type Game, type Size, type Wish } from '../api';
import { Ask, Bill, Dot, Field, Pending, Quiet, Wrong, Go } from '../parts';
import ShareBars, { breathes, leftOf } from '../ShareBars';
import { useWords } from '../words';
import { sceneOf, World } from '../World';
import Slider from './Slider';

interface More {
    templates: { id: number; name: string; text: string; picture: string | null }[];
    domains: { id: number; name: string; min: number; max: number }[];
}
const steps = ['game', 'size', 'rest', 'check'] as const;
type Step = (typeof steps)[number];

/** What of a game still fits into the share. null: it does not fit at all, and what is missing. */
function room(front: Front, game: Game) {
    const most = { ...game.most };
    let short: (typeof THREE)[number] | 'servers' | null = null;
    for (const what of THREE) {
        const left = leftOf(front.share, front.mode, what);
        if (left !== null && left < most[what]) most[what] = left;
        if (most[what] < game.least[what]) short ??= what;
    }
    if (leftOf(front.share, front.mode, 'servers') === 0) short = 'servers';
    return { most, short };
}

/** A new server, made in one card: its land lies above every step and grows with what is chosen. */
export default function Make({ front, onClose }: { front: Front; onClose: () => void }) {
    const { t, much, names } = useWords();
    const client = useQueryClient();
    const [step, setStep] = useState<Step>('game');
    const [id, setId] = useState<number | null>(front.games.length === 1 ? front.games[0]!.id : null);
    const [group, setGroup] = useState<string | null>(null);
    const [size, setSize] = useState<Size | null>(null);
    const [name, setName] = useState('');
    const [fields, setFields] = useState<Record<string, string>>({});
    const [image, setImage] = useState<string | null>(null);
    const [template, setTemplate] = useState(0);
    const [address, setAddress] = useState({ domain: 0, name: '' });
    const [press] = useState(key);
    const [busy, setBusy] = useState(false);
    const [trouble, setTrouble] = useState('');
    const [made, setMade] = useState<number | null>(null);
    const game = front.games.find((one) => one.id === id) ?? null;
    const fit = useMemo(() => (game ? room(front, game) : null), [front, game]);
    const more = useQuery({ queryKey: ['creat', 'more', id], enabled: id !== null, queryFn: () => get<More>(`${PEOPLE}/games/${id}`), staleTime: 60_000 });
    const now: Size | null = useMemo(() => {
        if (!game || !fit) return null;
        const start = size ?? game.start;
        const cut = { ...start };
        for (const what of THREE) cut[what] = Math.max(game.least[what], Math.min(fit.most[what], start[what]));
        for (const what of EXTRAS) cut[what] = Math.min(leftOf(front.share, front.mode, what) ?? 100, start[what]);
        return cut;
    }, [game, fit, size, front]);
    const top = useRef<HTMLDivElement>(null);
    useEffect(() => void top.current?.parentElement?.scrollTo?.(0, 0), [step]);

    const choose = (next: Game) => {
        if (next.id !== id) {
            setId(next.id);
            setSize(null);
            setFields({});
            setImage(null);
            setTemplate(0);
            setAddress({ domain: 0, name: '' });
        }
        setTrouble('');
        setStep('size');
    };
    const missing = game?.fields.some((one) => one.needed && !(fields[one.env] ?? one.value).trim());
    const ready = name.trim() !== '' && !missing && (address.domain === 0 || address.name.trim() !== '');
    const send = async () => {
        if (!game || !now) return;
        setBusy(true);
        setTrouble('');
        try {
            const { data } = await http.post<{ wish: Wish }>(PEOPLE, { game: game.id, version: game.version, name: name.trim(), press, size: now, fields, image, template: template || null, address: address.domain ? { domain: address.domain, name: address.name.trim() } : null });
            setMade(data.wish.id);
            void client.invalidateQueries({ queryKey: ['creat'] });
        } catch (error) {
            setTrouble(why(error));
            // The owner changed the game, or something else took the share: the card shows how it is now.
            void client.invalidateQueries({ queryKey: frontQuery.queryKey });
            if (wordOf(error)?.startsWith('short_')) setStep('size');
        }
        setBusy(false);
    };

    const look = game ? { scene: sceneOf(game, String(game.id)), seed: name.trim() || String(game.id) } : null;
    const land = game && now && fit && look && (
        <World scene={look.scene} seed={String(game.id)} mood={made === null ? 'dawn' : 'day'} size={now} most={game.most} />
    );
    if (made !== null) return <Progress id={made} front={front} onClose={onClose} land={(mood) => game && now && look && <World scene={look.scene} seed={String(game.id)} mood={mood} size={now} most={game.most} />} />;

    const place = steps.indexOf(step);
    const next = () => (step === 'check' ? void send() : setStep(steps[place + 1]!));
    const groups = front.groups.filter((one) => front.games.some((two) => two.group === one.id));
    const shown = front.games.filter((one) => group === null || one.group === group);
    const labels = { template: more.data?.templates.find((one) => one.id === template)?.name, domain: more.data?.domains.find((one) => one.id === address.domain)?.name };
    return (
        <Ask
            wide
            title={step === 'game' ? t('make.which') : t(`make.${step}`, { game: game?.name ?? '' })}
            busy={busy}
            onClose={onClose}
            footer={
                <>
                    <Button.Text onClick={() => (place === 0 ? onClose() : setStep(steps[place - 1]!))}>{t(place === 0 ? 'cancel' : 'back')}</Button.Text>
                    {step !== 'game' && (
                        <Button isLoading={busy} disabled={!game || !!fit?.short || (step !== 'size' && !ready)} onClick={next}>
                            {t(step === 'check' ? (front.approve ? 'make.ask' : 'make.go') : 'next')}
                        </Button>
                    )}
                </>
            }
        >
            <div ref={top} className='creat-steps' aria-label={t('make.step', { now: place + 1, all: steps.length })} role='img'>
                {steps.map((one, at) => (
                    <span key={one} data-on={at <= place || undefined} />
                ))}
            </div>
            {step === 'game' ? (
                <>
                    {groups.length > 0 && (
                        <div className='creat-buttons creat-groups'>
                            {[{ id: null, name: t('make.all') }, ...groups].map((one) => (
                                <button key={one.id ?? ''} type='button' className='creat-group' aria-pressed={group === one.id} onClick={() => setGroup(one.id)}>
                                    <bdi>{one.name}</bdi>
                                </button>
                            ))}
                        </div>
                    )}
                    <div className='creat-games'>
                        {shown.map((one) => {
                            const { short } = room(front, one);
                            return (
                                <button key={one.id} type='button' className='creat-game' data-on={one.id === id || undefined} disabled={!!short} onClick={() => choose(one)}>
                                    {one.picture ? <img src={one.picture} alt='' loading='lazy' /> : <World small scene={sceneOf(one, String(one.id))} seed={String(one.id)} mood={short ? 'night' : 'day'} size={{ memory: 1, cpu: 1, disk: 0.2 }} most={{ memory: 1, cpu: 1, disk: 1 }} />}
                                    <span className='creat-game-text'>
                                        <bdi className='creat-strong'>{one.name}</bdi>
                                        {one.text && <span className='creat-quiet'><bdi>{one.text}</bdi></span>}
                                        <span className='creat-quiet'>
                                            {short === 'servers' ? t('make.short_servers') : short ? t('make.short', { what: t(`what.${short}`), least: much(short, one.least[short]), left: much(short, leftOf(front.share, front.mode, short) ?? 0) }) : t('make.from', { memory: much('memory', one.least.memory), disk: much('disk', one.least.disk) })}
                                        </span>
                                    </span>
                                </button>
                            );
                        })}
                    </div>
                </>
            ) : (
                <div className='creat-stay'>
                    {land}
                    {step !== 'check' && now && <ShareBars share={front.share} mode={front.mode} wish={now} only={step === 'size' ? undefined : THREE} />}
                </div>
            )}
            {step === 'size' && game && now && fit && (
                <>
                    {THREE.map((what) => (
                        <Slider key={what} what={what} value={now[what]} least={game.least[what]} most={Math.max(game.least[what], fit.most[what])} onChange={(value) => setSize({ ...now, [what]: value })} help={fit.most[what] < game.most[what] ? t('make.your_most', { much: much(what, fit.most[what]) }) : undefined} />
                    ))}
                    <Quiet>{t('make.grows')}</Quiet>
                    {breathes(front.mode, 'memory') && <Quiet>{t('make.breathes')}</Quiet>}
                    <div className='creat-fields' data-three>
                        {EXTRAS.map((what) => {
                            const left = leftOf(front.share, front.mode, what) ?? 100;
                            return left === 0 ? null : (
                                <Field key={what} label={t(`what.${what}`)}>
                                    {(field) => <NumberInput id={field} min={0} max={Math.min(100, left)} value={now[what]} onValueChange={(value) => setSize({ ...now, [what]: Math.max(0, Math.min(left, Math.round(value ?? 0))) })} />}
                                </Field>
                            );
                        })}
                    </div>
                </>
            )}
            {step === 'rest' && game && (
                <>
                    <Field label={t('make.name')} help={t('make.name_help')}>
                        {(field) => <Input id={field} maxLength={60} autoComplete='off' autoFocus value={name} onChange={(event) => setName(event.target.value)} />}
                    </Field>
                    {game.images.length > 1 && (
                        <Field label={t('make.image')} help={t('make.image_help')}>
                            {(field) => <Select id={field} value={image ?? game.images[0]!.image} options={game.images.map((one) => ({ value: one.image, label: one.name }))} onChange={(value) => setImage(String(value))} />}
                        </Field>
                    )}
                    {game.fields.map((one) => (
                        <Own key={one.env} one={one} value={fields[one.env] ?? one.value} onChange={(value) => setFields({ ...fields, [one.env]: value })} />
                    ))}
                    {more.isLoading && <Pending error={null} again={() => undefined} />}
                    {!!more.data?.templates.length && (
                        <Field label={t('make.template')} help={more.data.templates.find((one) => one.id === template)?.text || t('make.template_help')}>
                            {(field) => <Select id={field} value={template} options={[{ value: 0, label: t('make.template_none') }, ...more.data.templates.map((one) => ({ value: one.id, label: one.name }))]} onChange={(value) => setTemplate(Number(value))} />}
                        </Field>
                    )}
                    {!!more.data?.domains.length && (
                        <>
                            <Field label={t('make.address')} help={t('make.address_help')}>
                                {(field) => <Select id={field} value={address.domain} options={[{ value: 0, label: t('make.address_none') }, ...more.data.domains.map((one) => ({ value: one.id, label: one.name }))]} onChange={(value) => setAddress({ ...address, domain: Number(value) })} />}
                            </Field>
                            {address.domain !== 0 && (
                                <Field label={t('make.address_name')} help={<bdi dir='ltr'>{`${address.name.trim() || '…'}.${labels.domain ?? ''}`}</bdi>}>
                                    {(field) => <Input id={field} dir='ltr' maxLength={63} autoComplete='off' value={address.name} onChange={(event) => setAddress({ ...address, name: event.target.value.toLowerCase() })} />}
                                </Field>
                            )}
                        </>
                    )}
                </>
            )}
            {step === 'check' && game && now && (
                <>
                    <Bill
                        rows={[
                            { name: t('make.name'), value: <bdi>{name.trim()}</bdi> },
                            { name: t('make.game_row'), value: <bdi>{game.name}</bdi> },
                            ...THREE.map((what) => ({ name: t(`what.${what}`), value: much(what, now[what]) })),
                            ...EXTRAS.filter((what) => now[what] > 0).map((what) => ({ name: t(`what.${what}`), value: much(what, now[what]) })),
                            ...game.fields.filter((one) => fields[one.env] !== undefined && one.kind !== 'switch' && one.kind !== 'truth').map((one) => ({ name: one.name, value: <bdi>{/pass|token|secret|key/i.test(one.env) && fields[one.env] ? '••••••' : fields[one.env] || '-'}</bdi> })),
                            ...(labels.template ? [{ name: t('make.template'), value: <bdi>{labels.template}</bdi> }] : []),
                            ...(labels.domain ? [{ name: t('make.address'), value: <bdi dir='ltr'>{`${address.name.trim()}.${labels.domain}`}</bdi> }] : []),
                        ]}
                    />
                    <Quiet>{t(front.approve ? 'make.then_ask' : 'make.then', { names: names([game.name]) })}</Quiet>
                </>
            )}
            <Wrong>{trouble}</Wrong>
        </Ask>
    );
}

function Own({ one, value, onChange }: { one: FormField; value: string; onChange: (value: string) => void }) {
    if (one.kind === 'switch' || one.kind === 'truth') {
        const [on, off] = one.kind === 'switch' ? ['1', '0'] : ['true', 'false'];
        return <Switch checked={value === on} onChange={(yes) => onChange(yes ? on! : off!)} label={one.name} description={one.help} controlPosition='end' />;
    }
    return (
        <Field label={one.name} help={one.help ? <bdi>{one.help}</bdi> : undefined}>
            {(id) =>
                one.kind === 'choice' ? (
                    <Select id={id} value={value} options={one.options!.map((option) => ({ value: option, label: option || '-' }))} onChange={(next) => onChange(String(next))} />
                ) : (
                    <Input id={id} dir='ltr' maxLength={2000} autoComplete='off' inputMode={one.kind === 'number' ? 'numeric' : undefined} value={value} onChange={(event) => onChange(event.target.value)} />
                )
            }
        </Field>
    );
}

const way = ['making', 'installing', 'finishing', 'ready'] as const;

/** From the wish to the server: dawn while it is made, day when it is there. */
function Progress({ id, front, onClose, land }: { id: number; front: Front; onClose: () => void; land: (mood: 'dawn' | 'day' | 'night') => React.ReactNode }) {
    const { t } = useWords();
    const wish = front.wishes.find((one) => one.id === id);
    const server = front.servers.find((one) => one.made === id);
    const status = server ? (server.step ?? 'ready') : (wish?.status ?? 'making');
    const at = way.indexOf(status as (typeof way)[number]);
    const over = status === 'failed' || status === 'refused';
    return (
        <Ask
            wide
            kept
            title={t(status === 'ready' ? 'progress.done' : over ? 'step.failed' : status === 'waiting' ? 'progress.asked' : 'progress.title')}
            onClose={onClose}
            footer={
                <>
                    <Button.Text onClick={onClose}>{t('close')}</Button.Text>
                    {server && status === 'ready' && (
                        <Go destination={{ to: '/server/$id', params: { id: server.id } }}>{t('progress.open')}</Go>
                    )}
                </>
            }
        >
            {land(status === 'ready' ? 'day' : over ? 'night' : 'dawn')}
            {status === 'waiting' ? (
                <p>{t('progress.waiting')}</p>
            ) : over ? (
                <>
                    <Wrong>{wish?.problem}</Wrong>
                    <Quiet>{t('wish.nothing_left')}</Quiet>
                </>
            ) : (
                <>
                    <ol className='creat-way' aria-live='polite'>
                        {way.map((one, place) => (
                            <li key={one} data-now={place === at || undefined} aria-current={place === at ? 'step' : undefined}>
                                <Dot tone={place < at || status === 'ready' ? 'good' : place === at ? 'wait' : 'quiet'} />
                                <span>{t(`progress.${one}`)}</span>
                            </li>
                        ))}
                    </ol>
                    {server?.problem && <Quiet>{server.problem}</Quiet>}
                    {status !== 'ready' && <Quiet>{t('progress.leave')}</Quiet>}
                </>
            )}
        </Ask>
    );
}
