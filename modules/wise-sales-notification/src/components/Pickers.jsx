import React from 'react';

const Lines = ({ dark = false, accent = false }) => (
    <div className="flex-1 space-y-1 min-w-0">
        <div className={`h-1 w-1/2 rounded-full ${dark ? 'bg-slate-600' : 'bg-slate-200'}`} />
        <div className={`h-1.5 w-full rounded-full ${accent ? 'bg-sky-400' : dark ? 'bg-slate-400' : 'bg-slate-400'}`} />
        <div className={`h-1 w-2/3 rounded-full ${dark ? 'bg-slate-600' : 'bg-slate-200'}`} />
    </div>
);

/**
 * Small drawing of each popup template for the template cards.
 */
export function TemplateSketch({ id }) {
    switch (id) {
        case 'template_2':
            return (
                <div className="w-full h-11 bg-white rounded-full shadow-sm flex items-center gap-2 px-2">
                    <div className="w-7 h-7 rounded-full bg-slate-200 shrink-0" />
                    <Lines />
                </div>
            );
        case 'template_3':
            return (
                <div className="w-full h-full rounded-md bg-gradient-to-br from-violet-200 via-sky-100 to-rose-100 flex items-center px-1.5">
                    <div className="w-full h-11 bg-white/70 backdrop-blur border border-solid border-white rounded-xl shadow-sm flex items-center gap-2 px-2">
                        <div className="w-7 h-7 rounded-lg bg-slate-200 shrink-0" />
                        <Lines />
                    </div>
                </div>
            );
        case 'template_4':
            return (
                <div className="w-4/5 h-8 bg-white border border-solid border-slate-200 rounded-md flex items-center gap-1.5 px-1.5">
                    <div className="w-5 h-5 rounded bg-slate-200 shrink-0" />
                    <Lines />
                </div>
            );
        case 'template_5':
            return (
                <div className="w-full h-11 bg-white rounded-xl shadow-sm border-0 border-l-4 border-solid border-[#776EFF] flex items-center gap-2 px-2">
                    <div className="w-7 h-7 rounded-md bg-slate-200 shrink-0" />
                    <Lines />
                </div>
            );
        case 'template_6':
            return (
                <div className="w-full h-11 bg-slate-900 rounded-xl border border-solid border-slate-800 flex items-center gap-2 px-2">
                    <div className="w-7 h-7 rounded-md bg-slate-700 border border-solid border-slate-600 shrink-0" />
                    <Lines dark accent />
                </div>
            );
        default:
            return (
                <div className="w-full h-11 bg-white rounded-lg shadow-sm flex items-center gap-2 px-2">
                    <div className="w-7 h-7 rounded-md bg-slate-200 shrink-0" />
                    <Lines />
                </div>
            );
    }
}

/**
 * Mini screen with the popup drawn in the chosen corner.
 */
export function CornerSketch({ id, active }) {
    const [v, h] = id.split('-');
    return (
        <div className={`relative w-full h-10 rounded-md border border-solid ${active ? 'border-blue-200 bg-white' : 'border-slate-200 bg-slate-50'}`}>
            <span
                className={`absolute w-6 h-2 rounded-sm ${active ? 'bg-blue-600' : 'bg-slate-300'}`}
                style={{ [v]: 5, [h]: 5 }}
            />
        </div>
    );
}
