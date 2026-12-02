<!doctype html>
<html lang="es">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Gestión de la Producción - Proagroindustria</title>
    <link rel="icon" type="image/png" href="<?php echo e(asset('Proagro.png')); ?>">
    <link rel="shortcut icon" type="image/png" href="<?php echo e(asset('Proagro.png')); ?>">
    <link rel="apple-touch-icon" href="<?php echo e(asset('Proagro.png')); ?>">
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=figtree:400,500,600,700&display=swap" rel="stylesheet" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css"
        integrity="sha512-DTOQO9RWCH3ppGqcWaEA1BIZOC6xxalwEsw9c2QQeAIftl+Vegovlnee1c9QX4TctnWMn13TZye+giMm8e2LwA=="
        crossorigin="anonymous" referrerpolicy="no-referrer" />
    <style>
        :root {
            --sky-50: #f0f9ff;
            --sky-100: #e0f2fe;
            --sky-200: #bae6fd;
            --sky-600: #0284c7;
            --sky-700: #0369a1;
            --slate-50: #f8fafc;
            --slate-100: #f1f5f9;
            --slate-200: #e2e8f0;
            --slate-400: #94a3b8;
            --slate-500: #64748b;
            --slate-600: #475569;
            --slate-700: #334155;
            --slate-800: #1e293b;
            --slate-900: #0f172a;
        }

        * {
            box-sizing: border-box;
        }

        html,
        body {
            margin: 0;
            padding: 0;
            min-height: 100%;
            font-family: 'Figtree', system-ui, sans-serif;
            background: #f8fafc;
            color: var(--slate-800);
        }

        button,
        input,
        select,
        textarea {
            font-family: inherit;
        }

        html,
        body,
        *,
        *::before,
        *::after {
            cursor: url('data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAADAAAAAwCAYAAABXAvmHAAAAAXNSR0IArs4c6QAAAARnQU1BAACxjwv8YQUAAAAJcEhZcwAADsMAAA7DAcdvqGQAAAPzSURBVGhD7ddvaBtlGADwW6dIcrn8aTPL5e7eey/J0rTuj+Zyd7nYWTZBC4OBjDDFD/4ZzH/rbO6SNmnWxVVXlVUF8csYm5ulY/hl6wfBb6N2Vq26NVyaIdbRdnWZtritq5VCxyPRL+W++M1k7H5wX573eR54ed/nhSMIi8VisVgsFsv9a2LLFvIHUXzQHL9nTARxviCgLwt+7rMLm0LhCy0tDnNOTSsE8ImCH5UKCH8xhZnVSwKfHd282WPOq1kFjPp/CgrnC340UEK+uckAf+oPzN0ygmivObcmGZg9+Dtm7xT8aPz7R5r3XmHp8g3MLF8KCNlyILDn8tatbnNNTTGCXMAI4g+uCfjc5Y3+VyZZ+kYBcSeLHPsNCAiKPHveXFORSCTWm2NV8Xkisb7E+Zb+4lmY4ugFQ8CfToQC2hxiYJb1rZR4/u3rAb59JBymK/kNB1TJrcUGxH018nLlCaLO4PmcgfHAtB8NGEHh9R+bm5+8iTkwOPZYCTFDKwILMz7mYlhrDdlzypIjKR4196m6ScSM3UIMLPEMXEHMnIGRMSngd39mfTCPGLhGM5/UZaVhsl8FdyrWweitChCwztynKsZirK2E2NkZxKwWEXt2KoAHxzaF24wm/PQ8z8KvtO/2C8+Kr9ZlxLv2rASe9ONvuXT5uqsnVvBq8nNEPl9n7vm/mxCEUNHvf/EXjM5M8+jbqzw7OC4Iu6/yzPLCBnrcllbet/VKYO+RwKlJH1Ga9J3zcBxcGXWlQVd1giCqfxolnvsYBB5uIxZWK0PNs1DE6Kt5Gp0iemJn7T1RqHxkShzx7o9vc3dve+Lh7I7GYEe709yrKhY2MLtXGpnRcqNvaIZmTizT7PBiPZcDgnjAmZK+th+Mgr0rAqQWWQx2tD9krq++vu1NVLfcR/RKZ4hD0jkipwzR6dg7xJHWFm9SPUBmo0uVE3CkRfB2xiLm8qpBr7V63CnlOHUoBrYjKtgrdz0rgi0Xhcq9JzMiODPSaboz/jzVJV0k8wo4k6Js7lM1G5M7GJeuvOTult9wp+RjpB6ZInMy2LsjYNceBVvqsX82RXaLs15NftnZpZz2aq0hc5+qy+ehzqPLg950POlKye850mKZ7FXAnv337ldmgMxK0KjF95hra0JlMClNXHT2xaG+Q34KZXZ6PGlVp1LREYculh1J8TcyFb3jyEh3XbU0A2u5ktFRSo/ebErHqbXxlnzC0ZTeRTXsV8OOrPInlVGm/ftE19qcmuDW1F6Ppvab42vVJ2PPUIdVcOrisHmt6iovEv9m23/+AziT0oeuo23Q0KlkzGv3BABY59bV4w0d8e3mNYvFYrFYLBbLfeJvlaxaRdQ/lIsAAAAASUVORK5CYII=') 4 4, auto !important;
        }

        a,
        a *,
        button,
        button *,
        input,
        select,
        textarea,
        [role="button"],
        label,
        .back-btn,
        .btn-save {
            cursor: url('data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAADAAAAAwCAYAAABXAvmHAAAAAXNSR0IArs4c6QAAAARnQU1BAACxjwv8YQUAAAAJcEhZcwAADsMAAA7DAcdvqGQAAAPzSURBVGhD7ddvaBtlGADwW6dIcrn8aTPL5e7eey/J0rTuj+Zyd7nYWTZBC4OBjDDFD/4ZzH/rbO6SNmnWxVVXlVUF8csYm5ulY/hl6wfBb6N2Vq26NVyaIdbRdnWZtritq5VCxyPRL+W++M1k7H5wX573eR54ed/nhSMIi8VisVgsFsv9a2LLFvIHUXzQHL9nTARxviCgLwt+7rMLm0LhCy0tDnNOTSsE8ImCH5UKCH8xhZnVSwKfHd282WPOq1kFjPp/CgrnC340UEK+uckAf+oPzN0ygmivObcmGZg9+Dtm7xT8aPz7R5r3XmHp8g3MLF8KCNlyILDn8tatbnNNTTGCXMAI4g+uCfjc5Y3+VyZZ+kYBcSeLHPsNCAiKPHveXFORSCTWm2NV8Xkisb7E+Zb+4lmY4ugFQ8CfToQC2hxiYJb1rZR4/u3rAb59JBymK/kNB1TJrcUGxH018nLlCaLO4PmcgfHAtB8NGEHh9R+bm5+8iTkwOPZYCTFDKwILMz7mYlhrDdlzypIjKR4196m6ScSM3UIMLPEMXEHMnIGRMSngd39mfTCPGLhGM5/UZaVhsl8FdyrWweitChCwztynKsZirK2E2NkZxKwWEXt2KoAHxzaF24wm/PQ8z8KvtO/2C8+Kr9ZlxLv2rASe9ONvuXT5uqsnVvBq8nNEPl9n7vm/mxCEUNHvf/EXjM5M8+jbqzw7OC4Iu6/yzPLCBnrcllbet/VKYO+RwKlJH1Ga9J3zcBxcGXWlQVd1giCqfxolnvsYBB5uIxZWK0PNs1DE6Kt5Gp0iemJn7T1RqHxkShzx7o9vc3dve+Lh7I7GYEe709yrKhY2MLtXGpnRcqNvaIZmTizT7PBiPZcDgnjAmZK+th+Mgr0rAqQWWQx2tD9krq++vu1NVLfcR/RKZ4hD0jkipwzR6dg7xJHWFm9SPUBmo0uVE3CkRfB2xiLm8qpBr7V63CnlOHUoBrYjKtgrdz0rgi0Xhcq9JzMiODPSaboz/jzVJV0k8wo4k6Js7lM1G5M7GJeuvOTult9wp+RjpB6ZInMy2LsjYNceBVvqsX82RXaLs15NftnZpZz2aq0hc5+qy+ehzqPLg950POlKye850mKZ7FXAnv337ldmgMxK0KjF95hra0JlMClNXHT2xaG+Q34KZXZ6PGlVp1LREYculh1J8TcyFb3jyEh3XbU0A2u5ktFRSo/ebErHqbXxlnzC0ZTeRTXsV8OOrPInlVGm/ftE19qcmuDW1F6Ppvab42vVJ2PPUIdVcOrisHmt6iovEv9m23/+AziT0oeuo23Q0KlkzGv3BABY59bV4w0d8e3mNYvFYrFYLBbLfeJvlaxaRdQ/lIsAAAAASUVORK5CYII=') 4 4, pointer !important;
        }

        .sidebar-container,
        .sidebar-container * {
            cursor: url('data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAADAAAAAwCAYAAABXAvmHAAAAAXNSR0IArs4c6QAAAARnQU1BAACxjwv8YQUAAAAJcEhZcwAADsMAAA7DAcdvqGQAAAICSURBVGhD7ddLqM5BGMdx1yTHbSVZqkOWCiskha0sTrJxWRBR2BAi5JJbyUZyj+ycs1C27pedlJWFJJdS7krRR0+eU2/TKTv//8l86635PzPz9DzvzPObmSFDKpVKpVKpVCr/LxiDkaV90IDduIlLmI6uckyrwVk8ww38xHZMLMe1FhxAL47iFS7gI9aUY1sJduILHkfQeIPvuRI9mFDOaRWYimO4jrV4i3N44A+95ZwAw0tbI0Qg+JrBvsd5bMnvH9iHJZic42fldmuHcmEYdmRQ8VuPhZnAaVzJ9l10Z7JHSj+Ng/sZaBDF/BQHO2yn0JftjZiDoaWfRsBovEwZvYbLmI/FGfAnrMOv/N6D13iC5bGKpc9/Tm6PlbiKh5nEslSkUKjDGXxwAo+yHXWytRWrgZMdQfZzO8+GWJl+bmEu5mESxpW+GiH/8TtZuHFCx56PAh+Bex0JfMaocn7jYBr25jaKcyES2Y8Z2NQht8HMcn5jxN0HZzqCG4iLWJFyGswu/TQGpmAVNqT2Py+C7yeUanUm0136aZw81EJ9NuNQ3osGoqec2wqiMLNAg0W5tUIiQ3UimXd58YvzoD010Emq0AeMLexdYctHzze8wPjOMa0Au+KNUNo7wdJcpb6yr3Fy2/z1DYDjmcS2sm9QEFeHlN4FZV+lUqlUKpVK5T/hN9f6MFBO/5D0AAAAAElFTkSuQmCC') 4 4, pointer !important;
        }

        .app-shell {
            display: flex;
            min-height: 100vh;
            background: #f8fafc;
        }

        .app-sidebar {
            display: none;
            width: 5rem;
            flex-shrink: 0;
            position: sticky;
            top: 0;
            height: 100vh;
            background: rgba(15, 23, 42, 0.95);
            color: #ffffff;
            border-right: 1px solid #1e293b;
            flex-direction: column;
            overflow: hidden;
            z-index: 50;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
            backdrop-filter: blur(4px);
            transition: width 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .app-sidebar:hover {
            width: 16rem;
        }

        @media (min-width: 768px) {
            .app-sidebar {
                display: flex;
            }
        }

        .app-sidebar-scroll {
            flex: 1;
            overflow-y: auto;
            overflow-x: hidden;
            padding: 1.5rem 0;
            display: flex;
            flex-direction: column;
            gap: 2rem;
        }

        .app-sidebar-scroll::-webkit-scrollbar {
            width: 6px;
        }

        .app-sidebar-scroll::-webkit-scrollbar-track {
            background: transparent;
        }

        .app-sidebar-scroll::-webkit-scrollbar-thumb {
            background: #334155;
            border-radius: 9999px;
        }

        .app-sidebar-scroll::-webkit-scrollbar-thumb:hover {
            background: #475569;
        }

        .app-brand {
            padding: 0 1rem;
            display: flex;
            flex-direction: column;
            align-items: center;
        }

        .app-brand-logo {
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: transform 0.2s;
            text-decoration: none;
        }

        .app-brand-logo:hover {
            transform: scale(1.05);
        }

        .app-brand-logo img {
            height: 3rem;
            width: auto;
            object-fit: contain;
            filter: drop-shadow(0 25px 25px rgba(0, 0, 0, 0.15));
            transition: all 0.3s ease;
        }

        .app-brand-text {
            text-align: center;
            transition: all 0.3s ease-in-out;
            white-space: nowrap;
            display: none;
            opacity: 0;
        }

        .app-sidebar:hover .app-brand-text {
            display: block;
            opacity: 1;
        }

        .app-brand-text h2 {
            margin: 0;
            font-size: 1.125rem;
            font-weight: 700;
            letter-spacing: 0.1em;
            text-transform: uppercase;
            color: #ffffff;
            line-height: 1.2;
        }

        .app-brand-text p {
            margin: 0.25rem 0 0;
            font-size: 0.75rem;
            font-weight: 500;
            color: #94a3b8;
            letter-spacing: 0.05em;
            line-height: 1.2;
        }

        .app-nav {
            padding: 0 0.75rem;
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

        .app-nav-link {
            display: flex;
            align-items: center;
            border-radius: 0.75rem;
            padding: 0.75rem;
            font-size: 0.875rem;
            font-weight: 700;
            color: #94a3b8;
            text-decoration: none;
            position: relative;
            overflow: hidden;
            white-space: nowrap;
            transition: all 0.2s ease;
        }

        .app-nav-link:hover {
            background: rgba(30, 41, 59, 0.5);
            color: #ffffff;
        }

        .app-nav-link.active {
            background: #1e293b;
            color: #ffffff;
            box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.2), 0 4px 6px -4px rgba(0, 0, 0, 0.2);
        }

        .app-nav-link .active-indicator {
            position: absolute;
            left: 0;
            top: 0;
            bottom: 0;
            width: 4px;
            background-color: #6366f1;
            border-top-right-radius: 9999px;
            border-bottom-right-radius: 9999px;
        }

        .app-nav-link .nav-icon {
            margin-right: 0.75rem;
            height: 1.5rem;
            width: 1.5rem;
            min-width: 24px;
            transition: color 0.3s;
            color: #64748b;
            flex-shrink: 0;
        }

        .app-nav-link:hover .nav-icon {
            color: #e4e4e7;
        }

        .app-nav-link.active .nav-icon {
            color: #ffffff;
        }

        .text-indigo-400 {
            color: #818cf8 !important;
        }

        .text-blue-400 {
            color: #60a5fa !important;
        }

        .text-orange-400 {
            color: #fb923c !important;
        }

        .text-red-400 {
            color: #f87171 !important;
        }

        .text-amber-400 {
            color: #fbbf24 !important;
        }

        .text-teal-400 {
            color: #2dd4bf !important;
        }

        .text-cyan-400 {
            color: #22d3ee !important;
        }

        .text-purple-400 {
            color: #c084fc !important;
        }

        .text-green-400 {
            color: #4ade80 !important;
        }

        .app-nav-link:hover .text-indigo-400 {
            color: #818cf8 !important;
        }

        .app-nav-link:hover .text-blue-400 {
            color: #60a5fa !important;
        }

        .app-nav-link:hover .text-orange-400 {
            color: #fb923c !important;
        }

        .app-nav-link:hover .text-red-400 {
            color: #f87171 !important;
        }

        .app-nav-link:hover .text-amber-400 {
            color: #fbbf24 !important;
        }

        .app-nav-link:hover .text-teal-400 {
            color: #2dd4bf !important;
        }

        .app-nav-link:hover .text-cyan-400 {
            color: #22d3ee !important;
        }

        .app-nav-link:hover .text-purple-400 {
            color: #c084fc !important;
        }

        .app-nav-link:hover .text-green-400 {
            color: #4ade80 !important;
        }

        .app-nav-link span {
            letter-spacing: 0.025em;
            transition: all 0.3s ease-in-out;
            display: none;
            opacity: 0;
            white-space: nowrap;
        }

        .app-sidebar:hover .app-nav-link span {
            display: inline;
            opacity: 1;
        }

        .app-sidebar-footer {
            padding: 1rem;
            background: rgba(15, 23, 42, 0.5);
            backdrop-filter: blur(4px);
            border-top: 1px solid rgba(30, 41, 59, 0.5);
            flex-shrink: 0;
        }

        .app-user-card {
            border-radius: 0.75rem;
            background: rgba(30, 41, 59, 0.5);
            padding: 0.5rem;
            border: 1px solid rgba(51, 65, 85, 0.5);
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.3s ease;
        }

        .app-sidebar:hover .app-user-card {
            justify-content: flex-start;
        }

        .app-user-inner {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            width: 100%;
        }

        .app-avatar {
            height: 2.25rem;
            width: 2.25rem;
            min-width: 36px;
            border-radius: 9999px;
            background: linear-gradient(135deg, #ec4899, #fb923c);
            display: flex;
            align-items: center;
            justify-content: center;
            color: #ffffff;
            font-weight: 700;
            font-size: 0.875rem;
            box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1);
            margin: 0 auto;
            transition: all 0.3s ease;
        }

        .app-sidebar:hover .app-avatar {
            margin: 0;
        }

        .app-user-meta {
            overflow: hidden;
            transition: all 0.3s ease-in-out;
            white-space: nowrap;
            display: none;
            opacity: 0;
        }

        .app-sidebar:hover .app-user-meta {
            display: block;
            opacity: 1;
        }

        .app-user-name {
            font-size: 0.875rem;
            font-weight: 700;
            color: #ffffff;
            margin: 0;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            line-height: 1.25;
        }

        .app-user-role {
            font-size: 10px;
            color: #94a3b8;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            margin: 2px 0 0;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .app-user-role .online {
            color: #34d399;
            font-weight: 600;
        }

        .app-main {
            flex: 1;
            min-width: 0;
            display: flex;
            flex-direction: column;
        }

        .app-header {
            position: sticky;
            top: 0;
            z-index: 40;
            height: 64px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 24px;
            background: rgba(255, 255, 255, .85);
            border-bottom: 1px solid #e2e8f0;
            backdrop-filter: blur(8px);
        }

        .app-header h1 {
            margin: 0;
            font-size: 18px;
            font-weight: 600;
            color: #0f172a;
        }

        .app-header-user {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .app-header-user span {
            font-size: 14px;
            font-weight: 500;
            color: #334155;
        }

        .app-header-avatar {
            width: 32px;
            height: 32px;
            border-radius: 999px;
            background: #e0e7ff;
            color: #4338ca;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
        }

        .app-header-user button,
        .app-header-user .logout-btn {
            border: 0;
            background: transparent;
            color: #94a3b8;
            padding: 8px;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }

        .app-header-user .logout-btn:hover {
            color: #dc2626;
        }

        .page {
            width: 100%;
            max-width: 72rem;
            margin: 0 auto;
            padding: 2.5rem 1.5rem 4rem;
        }

        .nav-row {
            display: flex;
            align-items: center;
            margin-bottom: 1.5rem;
        }

        .back-btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            color: var(--slate-700);
            background: #fff;
            padding: 9px 18px;
            border-radius: 12px;
            border: 1px solid var(--slate-200);
            font-size: 14px;
            font-weight: 700;
            text-decoration: none;
            box-shadow: 0 1px 3px rgba(0, 0, 0, .05);
            transition: all .2s;
        }

        .back-btn:hover {
            color: var(--sky-700);
            border-color: var(--sky-200);
            background: var(--sky-50);
            transform: translateY(-1px);
        }

        .hub-title-section {
            margin-bottom: 2.5rem;
        }

        .hub-title-section h2 {
            font-size: 1.875rem;
            font-weight: 700;
            color: #0f172a;
            margin: 0 0 0.5rem;
            letter-spacing: -0.02em;
        }

        .hub-title-section p {
            font-size: 0.95rem;
            color: #64748b;
            margin: 0;
        }

        .hub-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 2rem;
        }

        .hub-card-indigo:hover {
            border-color: #6366f1;
        }

        .icon-indigo {
            background-color: #eef2ff;
            color: #4f46e5;
        }

        .hub-card-rose:hover {
            border-color: #e11d48;
        }

        .icon-rose {
            background-color: #fff1f2;
            color: #e11d48;
        }

        @media (max-width: 1000px) {
            .hub-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 768px) {
            .hub-grid {
                grid-template-columns: 1fr;
            }
        }

        .hub-card {
            background: #ffffff;
            border-radius: 1.25rem;
            border: 2px solid transparent;
            padding: 3rem 2rem;
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
            text-decoration: none;
            box-shadow: 0 4px 20px -2px rgba(0, 0, 0, 0.05), 0 2px 6px -1px rgba(0, 0, 0, 0.02);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            cursor: pointer;
        }

        .hub-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 20px 30px -10px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
        }

        .hub-card-blue:hover {
            border-color: #3b82f6;
        }

        .hub-card-emerald:hover {
            border-color: #10b981;
        }

        .hub-icon-wrap {
            width: 5.5rem;
            height: 5.5rem;
            border-radius: 9999px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 1.75rem;
            font-size: 2.25rem;
            transition: transform 0.3s ease;
        }

        .hub-card:hover .hub-icon-wrap {
            transform: scale(1.1);
        }

        .icon-blue {
            background-color: #eff6ff;
            color: #2563eb;
        }

        .icon-emerald {
            background-color: #ecfdf5;
            color: #059669;
        }

        .hub-card-num {
            font-size: 0.875rem;
            font-weight: 700;
            color: #94a3b8;
            margin-bottom: 0.5rem;
        }

        .hub-card h3 {
            font-size: 1.35rem;
            font-weight: 700;
            color: #1e293b;
            margin: 0 0 0.6rem;
            letter-spacing: -0.01em;
        }

        .hub-card p {
            font-size: 0.875rem;
            color: #64748b;
            margin: 0;
            line-height: 1.5;
            max-width: 280px;
        }
    </style>
</head>

<body>
    <?php
        $authUser = auth()->user();
        $tenant = config('app.tenant');
        $rawLogo = is_object($tenant) ? ($tenant->logo ?? 'images/logovecode.png') : (data_get($tenant, 'logo') ?: 'images/logovecode.png');
        $tenantLogo = str_starts_with((string) $rawLogo, 'http') ? $rawLogo : asset(ltrim((string) $rawLogo, '/'));
        $tenantName = is_object($tenant) ? ($tenant->name ?? 'Vecode') : (data_get($tenant, 'name') ?: 'Vecode');
        $tenantSlug = is_object($tenant) ? ($tenant->slug ?? '') : (data_get($tenant, 'slug') ?: '');
        $brandTitle = $tenantSlug === 'proagro' ? 'Vecode' : (explode(' ', $tenantName)[0] ?? 'Vecode');
        $brandSubtitle = $tenantSlug === 'proagro' ? 'Logística Pro-Agroindustria' : $tenantName;
        $userName = $authUser->name ?? 'Usuario';
        $userRole = method_exists($authUser, 'getRoleNames') ? ($authUser->getRoleNames()->first() ?: 'Operador') : 'Operador';
        $isJefeOrAdmin = (bool) ($authUser && ($authUser->hasRole('Control de almacen') || $authUser->hasRole('Jefe de Almacen') || $authUser->hasRole('Jefe de Almacén') || $authUser->hasRole('Supervisor APT') || $authUser->hasRole('Admin') || ($authUser->is_admin ?? false)));
        $isSupervisorApt = (bool) ($authUser && $authUser->hasRole('Supervisor APT') && !$authUser->hasRole('Admin'));
        $isAuxSupApt = (bool) (!$isJefeOrAdmin && $authUser && $authUser->hasRole('Auxiliar de Supervision APT'));
    ?>

    <div class="app-shell">
        <aside class="app-sidebar sidebar-container">
            <div class="app-sidebar-scroll">
                <div class="app-brand">
                    <a href="<?php echo e(route('dashboard')); ?>" class="app-brand-logo">
                        <img src="<?php echo e($tenantLogo); ?>" alt="<?php echo e($tenantName); ?>"
                            onerror="this.src='<?php echo e(asset('images/logovecode.png')); ?>'">
                    </a>
                    <div class="app-brand-text">
                        <h2><?php echo e($brandTitle); ?></h2>
                        <p><?php echo e($brandSubtitle); ?></p>
                    </div>
                </div>
                <nav class="app-nav">
                    <a href="<?php echo e(route('dashboard')); ?>" class="app-nav-link" title="Inicio">
                        <svg class="nav-icon" xmlns="http://www.w3.org/2000/svg" width="24" height="24"
                            viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round">
                            <rect width="7" height="9" x="3" y="3" rx="1" />
                            <rect width="7" height="5" x="14" y="3" rx="1" />
                            <rect width="7" height="9" x="14" y="12" rx="1" />
                            <rect width="7" height="5" x="3" y="16" rx="1" />
                        </svg>
                        <span>Inicio</span>
                    </a>
                    <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('view commercialization')): ?>
                        <a href="<?php echo e(route('sales.index')); ?>" class="app-nav-link" title="Comercialización">
                            <svg class="nav-icon" xmlns="http://www.w3.org/2000/svg" width="24" height="24"
                                viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                stroke-linecap="round" stroke-linejoin="round">
                                <rect width="8" height="4" x="8" y="2" rx="1" ry="1" />
                                <path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2" />
                                <path d="M12 11h4" />
                                <path d="M12 16h4" />
                                <path d="M8 11h.01" />
                                <path d="M8 16h.01" />
                            </svg>
                            <span>Comercialización</span>
                        </a>
                    <?php endif; ?>
                    <?php if($authUser?->hasRole('Admin') || $authUser?->can('view traffic')): ?>
                        <a href="<?php echo e(route('traffic.index')); ?>" class="app-nav-link" title="Tráfico">
                            <svg class="nav-icon" xmlns="http://www.w3.org/2000/svg" width="24" height="24"
                                viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                stroke-linecap="round" stroke-linejoin="round">
                                <path d="M14 18V6a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2v11a1 1 0 0 0 1 1h2" />
                                <path d="M15 18H9" />
                                <path d="M19 18h2a1 1 0 0 0 1-1v-3.65a1 1 0 0 0-.22-.624l-3.48-4.35A1 1 0 0 0 17.52 8H14" />
                                <circle cx="17" cy="18.5" r="2.5" />
                                <circle cx="7" cy="18.5" r="2.5" />
                            </svg>
                            <span>Tráfico</span>
                        </a>
                    <?php endif; ?>
                    <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('view surveillance')): ?>
                        <a href="<?php echo e(route('surveillance.index')); ?>" class="app-nav-link" title="Vigilancia">
                            <svg class="nav-icon" xmlns="http://www.w3.org/2000/svg" width="24" height="24"
                                viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                stroke-linecap="round" stroke-linejoin="round">
                                <circle cx="11" cy="11" r="8" />
                                <path d="m21 21-4.3-4.3" />
                            </svg>
                            <span>Vigilancia</span>
                        </a>
                    <?php endif; ?>
                    <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('view documentation')): ?>
                        <a href="<?php echo e(route('documentation.index')); ?>" class="app-nav-link" title="Documentación">
                            <svg class="nav-icon" xmlns="http://www.w3.org/2000/svg" width="24" height="24"
                                viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                stroke-linecap="round" stroke-linejoin="round">
                                <path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z" />
                                <path d="M14 2v4a2 2 0 0 0 2 2h4" />
                                <path d="M10 9H8" />
                                <path d="M16 13H8" />
                                <path d="M16 17H8" />
                            </svg>
                            <span>Documentación</span>
                        </a>
                    <?php endif; ?>
                    <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('view scale')): ?>
                        <a href="<?php echo e(route('scale.index')); ?>" class="app-nav-link" title="Báscula">
                            <svg class="nav-icon" xmlns="http://www.w3.org/2000/svg" width="24" height="24"
                                viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                stroke-linecap="round" stroke-linejoin="round">
                                <path d="m16 16 3-8 3 8c-.87.65-1.92 1-3 1s-2.13-.35-3-1Z" />
                                <path d="m2 16 3-8 3 8c-.87.65-1.92 1-3 1s-2.13-.35-3-1Z" />
                                <path d="M7 21h10" />
                                <path d="M12 3v18" />
                                <path d="M3 7h2c2 0 5-1 7-2 2 1 5 2 7 2h2" />
                            </svg>
                            <span>Báscula</span>
                        </a>
                    <?php endif; ?>
                    <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('view dock')): ?>
                        <a href="<?php echo e(route('dock.index')); ?>" class="app-nav-link" title="Muelle">
                            <svg class="nav-icon" xmlns="http://www.w3.org/2000/svg" width="24" height="24"
                                viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                stroke-linecap="round" stroke-linejoin="round">
                                <path
                                    d="M2 21c.6.5 1.2 1 2.5 1 2.5 0 2.5-2 5-2 1.3 0 1.9.5 2.5 1 .6.5 1.2 1 2.5 1 2.5 0 2.5-2 5-2 1.3 0 1.9.5 2.5 1" />
                                <path d="M19.38 20A11.6 11.6 0 0 0 21 14l-9-4-9 4c0 2.9.94 5.34 2.81 7.76" />
                                <path d="M19 13V7a2 2 0 0 0-2-2H7a2 2 0 0 0-2 2v6" />
                                <path d="M12 10v4" />
                                <path d="M12 2v3" />
                            </svg>
                            <span>Muelle</span>
                        </a>
                    <?php endif; ?>
                    <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('view apt')): ?>
                        <a href="<?php echo e(route('apt.index')); ?>" class="app-nav-link active" title="APT">
                            <div class="active-indicator"></div>
                            <svg class="nav-icon" xmlns="http://www.w3.org/2000/svg" width="24" height="24"
                                viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                stroke-linecap="round" stroke-linejoin="round">
                                <path
                                    d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z" />
                                <path d="m3.3 7 8.7 5 8.7-5" />
                                <path d="M12 22V12" />
                            </svg>
                            <span>APT</span>
                        </a>
                    <?php endif; ?>
                    <?php if($authUser?->hasRole('Admin') || $authUser?->can('view commercialization') || $authUser?->can('view documentation')): ?>
                        <a href="<?php echo e(route('clients.index')); ?>" class="app-nav-link" title="Clientes">
                            <svg class="nav-icon" xmlns="http://www.w3.org/2000/svg" width="24" height="24"
                                viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                stroke-linecap="round" stroke-linejoin="round">
                                <path d="M6 22V4a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v18Z" />
                                <path d="M6 12H4a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h2" />
                                <path d="M18 9h2a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2h-2" />
                                <path d="M10 6h4" />
                                <path d="M10 10h4" />
                                <path d="M10 14h4" />
                                <path d="M10 18h4" />
                            </svg>
                            <span>Clientes</span>
                        </a>
                    <?php endif; ?>
                    <?php if(($authUser?->hasRole('Admin') || $authUser?->hasRole('Estibadores') || $authUser?->hasRole('estibadores') || $authUser?->can('view apt')) && (!$authUser?->hasAnyRole(['Supervisor APT', 'Auxiliar de Supervision APT']) || $authUser?->hasRole('Admin'))): ?>
                        <a href="<?php echo e(route('apt.estibadores')); ?>"
                            class="app-nav-link <?php echo e(request()->routeIs('apt.estibadores') ? 'active' : ''); ?>"
                            title="Estibadores">
                            <?php if(request()->routeIs('apt.estibadores')): ?>
                                <div class="active-indicator"></div>
                            <?php endif; ?>
                            <svg class="nav-icon" xmlns="http://www.w3.org/2000/svg" width="24" height="24"
                                viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                stroke-linecap="round" stroke-linejoin="round">
                                <path
                                    d="m12.83 2.18a2 2 0 0 0-1.66 0L2.6 6.08a1 1 0 0 0 0 1.83l8.58 3.91a2 2 0 0 0 1.66 0l8.58-3.9a1 1 0 0 0 0-1.83Z" />
                                <path d="m22 17.65-9.17 4.16a2 2 0 0 1-1.66 0L2 17.65" />
                                <path d="m22 12.65-9.17 4.16a2 2 0 0 1-1.66 0L2 12.65" />
                            </svg>
                            <span>Estibadores</span>
                        </a>
                    <?php endif; ?>
                    <?php if($authUser?->hasRole('Admin')): ?>
                        <a href="<?php echo e(route('admin.users.index')); ?>" class="app-nav-link" title="Administración">
                            <svg class="nav-icon" xmlns="http://www.w3.org/2000/svg" width="24" height="24"
                                viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                stroke-linecap="round" stroke-linejoin="round">
                                <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" />
                                <circle cx="9" cy="7" r="4" />
                                <path d="M22 21v-2a4 4 0 0 0-3-3.87" />
                                <path d="M16 3.13a4 4 0 0 1 0 7.75" />
                            </svg>
                            <span>Administración</span>
                        </a>
                    <?php endif; ?>
                </nav>
            </div>
            <div class="app-sidebar-footer">
                <div class="app-user-card">
                    <div class="app-user-inner">
                        <div class="app-avatar"><?php echo e(mb_substr($userName, 0, 1)); ?></div>
                        <div class="app-user-meta">
                            <p class="app-user-name"><?php echo e($userName); ?></p>
                            <p class="app-user-role"><?php echo e($userRole); ?> • <span class="online">ONLINE</span></p>
                        </div>
                    </div>
                </div>
            </div>
        </aside>

        <div class="app-main">
            <header class="app-header">
                <h1>Gestión de la Producción</h1>
                <div class="app-header-user">
                    <span><?php echo e($userName); ?></span>
                    <div class="app-header-avatar"><?php echo e(mb_substr($userName, 0, 1)); ?></div>
                    <form method="POST" action="<?php echo e(route('logout')); ?>">
                        <?php echo csrf_field(); ?>
                        <button type="submit" class="logout-btn" title="Cerrar sesión">
                            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24"
                                fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                                stroke-linejoin="round">
                                <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4" />
                                <polyline points="16 17 21 12 16 7" />
                                <line x1="21" x2="9" y1="12" y2="12" />
                            </svg>
                        </button>
                    </form>
                </div>
            </header>

            <main class="page">
                <div class="nav-row">
                    <a class="back-btn" href="<?php echo e(route('apt.production')); ?>">
                        <i class="fa-solid fa-arrow-left"></i> Volver a Gestión de almacenes
                    </a>
                </div>

                <div class="hub-title-section">
                    <h2>Gestión de la producción</h2>
                </div>

                <div class="hub-grid">
                    <?php if(!$isAuxSupApt && !$isSupervisorApt): ?>
                        <a href="<?php echo e(route('apt.management')); ?>" class="hub-card hub-card-blue">
                            <div class="hub-icon-wrap icon-blue">
                                <i class="fa-solid fa-user-gear"></i>
                            </div>
                            <h3>Asignación Lote Empleado</h3>
                            <p>Completar datos para iniciar el turno y asignar el lote.</p>
                        </a>
                    <?php else: ?>
                        <a href="<?php echo e(route('apt.management.activity')); ?>" class="hub-card hub-card-blue">
                            <div class="hub-icon-wrap icon-blue">
                                <i class="fa-solid fa-industry"></i>
                            </div>
                            <h3><?php echo e($isSupervisorApt ? 'Gestión de la producción (Modificaciones)' : 'Gestión de la producción / Captura'); ?></h3>
                            <p><?php echo e($isSupervisorApt ? 'Modificaciones de captura e incidencias de producción.' : 'Captura y seguimiento de actividades de producción.'); ?></p>
                        </a>
                    <?php endif; ?>

                    <a href="<?php echo e(route('apt.management.lots.report')); ?>" class="hub-card hub-card-emerald">
                        <div class="hub-icon-wrap icon-emerald">
                            <i class="fa-solid fa-clipboard-list"></i>
                        </div>
                        <h3>Reporte de Lotes</h3>
                        <p>Consulta e historial de reportes de lotes y turnos registrados.</p>
                    </a>

                    <?php if($isJefeOrAdmin): ?>
                        <a href="<?php echo e(route('apt.management.assignments.control')); ?>" class="hub-card hub-card-rose">
                            <div class="hub-icon-wrap icon-rose">
                                <i class="fa-solid fa-arrows-rotate"></i>
                            </div>
                            <h3>Control de Asignaciones</h3>
                            <p>Administra el cierre y reapertura de lotes asignados.</p>
                        </a>
                    <?php endif; ?>
                </div>
            </main>
        </div>
    </div>
</body>

</html><?php /**PATH C:\xampp\htdocs\Proagroindustria2\resources\views/production/hub.blade.php ENDPATH**/ ?>