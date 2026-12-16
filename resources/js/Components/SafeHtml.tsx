import { useMemo } from 'react';

type Props = {
    html?: string | null;
    className?: string;
};

/**
 * Render staff-authored HTML (TinyMCE notes) after stripping scripts and event handlers.
 */
export default function SafeHtml({ html, className }: Props) {
    const sanitized = useMemo(() => sanitizeHtml(html || ''), [html]);

    if (!sanitized) {
        return null;
    }

    return (
        <div
            className={className}
            dangerouslySetInnerHTML={{ __html: sanitized }}
        />
    );
}

function sanitizeHtml(dirty: string): string {
    if (!dirty || typeof window === 'undefined') {
        return '';
    }

    const doc = new DOMParser().parseFromString(dirty, 'text/html');
    doc.querySelectorAll('script,iframe,object,embed,link,meta,style,form,input,button,textarea,select').forEach((el) => el.remove());

    doc.body.querySelectorAll('*').forEach((el) => {
        [...el.attributes].forEach((attr) => {
            const name = attr.name.toLowerCase();
            const value = attr.value.trim();
            if (name.startsWith('on') || name === 'srcdoc') {
                el.removeAttribute(attr.name);
                return;
            }
            if ((name === 'href' || name === 'src' || name === 'xlink:href') && /^\s*javascript:/i.test(value)) {
                el.removeAttribute(attr.name);
                return;
            }
            // Rewrite absolute or relative TinyMCE /storage/ URLs (e.g. https://somaxpert.com/storage/...,
            // http://127.0.0.1:8000/storage/..., or ../../../storage/...) to root-relative /storage/...
            if (el.tagName === 'IMG' && name === 'src') {
                if (/^https?:\/\//i.test(value)) {
                    try {
                        const parsed = new URL(value);
                        if (parsed.pathname.includes('/storage/') && parsed.pathname.includes('tinymce_images')) {
                            el.setAttribute(attr.name, parsed.pathname);
                        }
                    } catch {
                        // leave non-URL values untouched
                    }
                } else if (/^(?:\.\.?\/)+storage\//i.test(value) || /^storage\//i.test(value)) {
                    const cleaned = value.replace(/^(?:\.\.?\/)+/i, '').replace(/^\/+/, '');
                    el.setAttribute(attr.name, '/' + cleaned);
                }
            }
        });
    });

    return doc.body.innerHTML;
}
