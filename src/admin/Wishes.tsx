import { Button, http, TextArea, toast } from '@pterodactyl/sdk';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { ADMIN, get, why, type Mode, type Share, type Wish } from '../api';
import { Ask, Dot, Empty, Field, Has, Pending, Quiet, Wrong } from '../parts';
import ShareBars from '../ShareBars';
import { useWords } from '../words';
import { sceneOf, World } from '../World';

interface Row extends Wish {
    user: { id: number; name: string } | null;
    fits: Share | null;
}

export default function Wishes() {
    const { t, moment } = useWords();
    const { data, error, refetch } = useQuery({ queryKey: ['creat-admin', 'wishes'], queryFn: () => get<{ approve: boolean; waiting: Row[]; past: Row[] }>(`${ADMIN}/wishes`), refetchInterval: 20_000 });
    const [card, setCard] = useState<{ one: Row; yes: boolean } | null>(null);
    if (!data) return <Pending error={error} again={() => void refetch()} />;
    return (
        <>
            {data.waiting.length === 0 ? (
                <Empty title={t('wishes.none')}>
                    <Quiet>{t(data.approve ? 'wishes.none_on' : 'wishes.none_off')}</Quiet>
                </Empty>
            ) : (
                <div className='creat-grid'>
                    {data.waiting.map((one) => (
                        <article key={one.id} className='creat-card'>
                            <World small scene={sceneOf(one, one.name)} seed={String(one.id)} mood='dawn' size={one.size} most={one.size} />
                            <div className='creat-card-body'>
                                <div>
                                    <h2>
                                        <bdi>{one.name}</bdi>
                                    </h2>
                                    <Quiet>{t('wishes.from', { user: one.user?.name ?? '-', game: one.game, at: moment(one.at) })}</Quiet>
                                </div>
                                <Has size={one.size} />
                                <div className='creat-card-end'>
                                    <div className='creat-buttons'>
                                        <Button onClick={() => setCard({ one, yes: true })}>{t('wishes.yes')}</Button>
                                        <Button isSecondary onClick={() => setCard({ one, yes: false })}>
                                            {t('wishes.no')}
                                        </Button>
                                    </div>
                                </div>
                            </div>
                        </article>
                    ))}
                </div>
            )}
            {data.past.length > 0 && (
                <ul className='creat-list'>
                    {data.past.map((one) => (
                        <li key={one.id}>
                            <div className='creat-row'>
                                <div>
                                    <p className='creat-state'>
                                        <Dot tone={one.status === 'ready' ? 'good' : one.status === 'failed' || one.status === 'refused' ? 'bad' : one.status === 'gone' ? 'quiet' : 'wait'} />
                                        <bdi className='creat-strong'>{one.name}</bdi>
                                    </p>
                                    <Quiet>{t('wishes.from', { user: one.user?.name ?? '-', game: one.game, at: moment(one.at) })}</Quiet>
                                    {one.problem && <Quiet>{one.problem}</Quiet>}
                                </div>
                                <span className='creat-end'>{t(`step.${one.status}`)}</span>
                            </div>
                        </li>
                    ))}
                </ul>
            )}
            {card && <Decide {...card} onClose={() => setCard(null)} />}
        </>
    );
}

function Decide({ one, yes, onClose }: { one: Row; yes: boolean; onClose: () => void }) {
    const { t } = useWords();
    const client = useQueryClient();
    const [note, setNote] = useState('');
    const [busy, setBusy] = useState(false);
    const [trouble, setTrouble] = useState('');
    const go = async () => {
        setBusy(true);
        try {
            await http.post(`${ADMIN}/wishes/${one.id}`, { yes, note: note.trim() });
            toast.success(t(yes ? 'wishes.said_yes' : 'wishes.said_no'));
            void client.invalidateQueries({ queryKey: ['creat-admin'] });
            void client.invalidateQueries({ queryKey: ['creat'] });
            onClose();
        } catch (error) {
            setTrouble(why(error));
            setBusy(false);
            void client.invalidateQueries({ queryKey: ['creat-admin', 'wishes'] });
        }
    };
    const { data } = useQuery({ queryKey: ['creat-admin', 'options'], queryFn: () => get<{ mode: Mode }>(`${ADMIN}/options`) });
    return (
        <Ask
            title={t(yes ? 'wishes.yes_title' : 'wishes.no_title', { name: one.name })}
            busy={busy}
            onClose={onClose}
            footer={
                <>
                    <Button.Text onClick={onClose}>{t('cancel')}</Button.Text>
                    <Button isLoading={busy} onClick={() => void go()}>
                        {t(yes ? 'wishes.yes' : 'wishes.no')}
                    </Button>
                </>
            }
        >
            {one.fits && data && (
                <>
                    <Quiet>{t('wishes.share', { user: one.user?.name ?? '-' })}</Quiet>
                    <ShareBars share={one.fits} mode={data.mode} />
                </>
            )}
            <Field label={t('wishes.note')} help={t('wishes.note_help')}>
                {(id) => <TextArea id={id} rows={2} maxLength={300} value={note} onChange={(event) => setNote(event.target.value)} />}
            </Field>
            <Wrong>{trouble}</Wrong>
        </Ask>
    );
}
