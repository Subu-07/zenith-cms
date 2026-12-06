import { createZiraApp } from '../../vendor/ziraphp/impulse/resources/js/index.js';
import './admin.css';

const pages = import.meta.glob('./Pages/**/*.vue');

createZiraApp({
    id: 'zenith-admin',
    resolve: (name) => {
        const page = pages[`./Pages/${name}.vue`];
        if (!page) throw new Error(`Unknown admin page: ${name}`);
        return page();
    },
    onPage: (page) => {
        const app = page.props.app?.name ?? 'Zenith CMS';
        document.title = page.props.title ? `${page.props.title} · ${app}` : `Admin · ${app}`;
    },
});
