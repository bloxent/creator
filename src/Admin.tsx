import { PageContentBlock, PageHeading, Spinner, useNavigationBlocker, usePanelLocation, usePanelNavigate } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { useEffect, useState } from 'react';
import Games from './admin/Games';
import Overview from './admin/Overview';
import People from './admin/People';
import Settings from './admin/Settings';
import Shares from './admin/Shares';
import Wishes from './admin/Wishes';
import { ADMIN, get } from './api';
import { Tabs } from './parts';
import { useWords } from './words';

const tabs = ['overview', 'games', 'shares', 'people', 'wishes', 'settings'] as const;
export type AdminTab = (typeof tabs)[number];

export default function Admin() {
    const { t, dir, silent } = useWords();
    const search = usePanelLocation().search as Record<string, unknown> | undefined;
    const go = usePanelNavigate();
    const tab = tabs.find((one) => one === search?.tab) ?? 'overview';
    const [dirty, setDirty] = useState(false);
    const { data } = useQuery({ queryKey: ['creat-admin', 'count'], queryFn: () => get<{ waiting: number }>(`${ADMIN}/count`), refetchInterval: 60_000 });
    useNavigationBlocker(dirty, { message: t('leave') });
    // Whoever leaves with changes was asked by the panel.
    useEffect(() => setDirty(false), [tab]);
    const open = (next: AdminTab) => {
        if (next !== tab) void go({ extension: 'creator', screen: 'admin', ...(next === 'overview' ? {} : { search: { tab: next } }) });
    };
    if (silent) {
        return (
            <PageContentBlock title='Creator'>
                <Spinner size='large' centered />
            </PageContentBlock>
        );
    }
    return (
        <PageContentBlock title={t('title')}>
            <div dir={dir} className='creat-page'>
                <PageHeading title={t('title')} description={t('admin.about')} />
                <Tabs label={t('title')} now={tab} onChange={open} all={tabs.map((id) => ({ id, name: t(`admin.${id}`), count: id === 'wishes' ? data?.waiting : undefined }))} />
                <div key={tab} role='tabpanel' id='creat-panel' aria-labelledby={`creat-tab-${tab}`} className='creat-in'>
                    {tab === 'overview' && <Overview open={open} />}
                    {tab === 'games' && <Games />}
                    {tab === 'shares' && <Shares />}
                    {tab === 'people' && <People />}
                    {tab === 'wishes' && <Wishes />}
                    {tab === 'settings' && <Settings dirty={dirty} onDirty={setDirty} />}
                </div>
            </div>
        </PageContentBlock>
    );
}
