import React, { useEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { AlertCircle, ImageIcon, Search } from 'lucide-react';

const isColor = (value) => /^#[0-9a-f]{3,8}$/i.test(String(value));

// Formats an amount like wc_price(), from the store's currency settings.
const formatMoney = (amount, c) => {
    const [whole, cents] = Math.abs(Number(amount)).toFixed(c.decimals).split('.');
    const number = (cents ? `${whole.replace(/\B(?=(\d{3})+(?!\d))/g, c.thousandSep)}${c.decimalSep}${cents}` : whole.replace(/\B(?=(\d{3})+(?!\d))/g, c.thousandSep));
    const signed = Number(amount) < 0 ? '-' : '';
    switch (c.position) {
        case 'right': return `${signed}${number}${c.symbol}`;
        case 'left_space': return `${signed}${c.symbol} ${number}`;
        case 'right_space': return `${signed}${number} ${c.symbol}`;
        default: return `${signed}${c.symbol}${number}`;
    }
};

const ucfirst = (text) => text.charAt(0).toUpperCase() + text.slice(1);

// Same Lucide icons as WiseCart::goal_icon()
const GOAL_PATHS = {
    truck: (
        <>
            <path d="M10 17h4V5H2v12h3" />
            <path d="M14 8h4l4 4v5h-2" />
            <circle cx="7.5" cy="17.5" r="2.5" />
            <circle cx="17.5" cy="17.5" r="2.5" />
        </>
    ),
    tag: (
        <>
            <path d="M19 5 5 19" />
            <circle cx="6.5" cy="6.5" r="2.5" />
            <circle cx="17.5" cy="17.5" r="2.5" />
        </>
    ),
    gift: (
        <>
            <rect x="3" y="8" width="18" height="4" rx="1" />
            <path d="M12 8v13" />
            <path d="M19 12v7a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2v-7" />
            <path d="M7.5 8a2.5 2.5 0 0 1 0-5C10 3 12 8 12 8s2-5 4.5-5a2.5 2.5 0 0 1 0 5" />
        </>
    ),
    check: <path d="M20 6 9 17l-5-5" />,
};

const GoalIcon = ({ name }) => (
    <svg className="wisecart-goal-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
        {GOAL_PATHS[name] || GOAL_PATHS.gift}
    </svg>
);

/**
 * The goals with what each still needs, like WiseCart::get_goal_state(). Without real goals it uses
 * an example free delivery goal a little above the sample cart.
 */
const goalState = (goals, subtotal, s) => {
    const list = (goals.length ? goals : [{ id: 'example', label: 'free delivery (example)', threshold: Math.ceil((subtotal * 1.6 || 100) / 10) * 10, icon: 'truck' }])
        .map((g) => {
            const current = g.current ?? subtotal;
            // The free delivery line follows the setting as it is typed
            const note = g.id === 'free_shipping' || g.id === 'example' ? s.wc_free_shipping_note : g.note || '';
            return { ...g, note, current, reached: current >= g.threshold };
        })
        .sort((a, b) => a.threshold - b.threshold);
    const nextGoal = list.find((g) => !g.reached);
    return { list, max: list[list.length - 1].threshold, next: nextGoal ? { ...nextGoal, remaining: nextGoal.threshold - nextGoal.current } : null };
};

/**
 * Same markup as WiseCart::render_progress_bar().
 */
function ProgressBar({ state, subtotal, currency, s }) {
    const { list, max, next } = state;
    const money = (amount) => formatMoney(amount, currency);

    const steps = [];
    if (list.length > 1) {
        let then = true;
        list.forEach((g) => {
            if (g.reached) {
                steps.push(<span key={g.id} className="is-reached">✓ {ucfirst(g.label)}</span>);
            } else if (next && g.id !== next.id) {
                steps.push(<span key={g.id}>{then ? `Then ${g.label} at ${money(g.threshold)}` : `${ucfirst(g.label)} at ${money(g.threshold)}`}</span>);
                then = false;
            }
        });
    }
    const note = next
        ? next.note.replaceAll('{threshold}', money(next.threshold)).replaceAll('{amount}', money(next.remaining))
        : s.wc_goals_done_note;

    return (
        <div className={`wisecart-goal${next ? '' : ' is-complete'}`}>
            <div className="wisecart-goal-head">
                <GoalIcon name={next ? next.icon : 'check'} />
                <span className="wisecart-goal-text">
                    {next ? `Add ${money(next.remaining)} for ${next.label}` : list.length > 1 ? 'All rewards unlocked' : `${ucfirst(list[0].label)} unlocked`}
                </span>
                {next && <span className="wisecart-goal-amount">{money(next.current)} / {money(next.threshold)}</span>}
            </div>
            {note && <p className="wisecart-goal-note">{note}</p>}
            <div className="wisecart-goal-track">
                <span className="wisecart-goal-fill" style={{ width: `${Math.min(100, (subtotal / max) * 100)}%` }} />
                {list.map((g) => (
                    <span key={g.id} className={`wisecart-goal-dot${g.reached ? ' is-reached' : ''}`} style={{ left: `${(g.threshold / max) * 100}%` }} title={ucfirst(g.label)} />
                ))}
            </div>
            {steps.length > 0 && <div className="wisecart-goal-steps">{steps}</div>}
        </div>
    );
}

/**
 * Same markup as WiseCart::render_suggestions(), with the store's next products.
 */
function Suggestions({ items, label }) {
    const prevent = (e) => e.preventDefault();
    return (
        <div className="wisecart-suggestions">
            <p className="wisecart-suggestions-title">Add one for {label}</p>
            <div className="wisecart-suggestions-row">
                {items.map((item) => (
                    <div className="wisecart-suggestion" key={item.name}>
                        <a className="wisecart-suggestion-image" href="#" onClick={prevent}><img src={item.image} alt="" /></a>
                        <div className="wisecart-suggestion-info">
                            <a className="wisecart-suggestion-name" href="#" onClick={prevent}>{item.name}</a>
                            <span className="wisecart-suggestion-price" dangerouslySetInnerHTML={{ __html: item.priceHtml }} />
                        </div>
                        <button type="button" className="wisecart-suggestion-add" aria-label={`Add ${item.name} to your cart`}>+</button>
                    </div>
                ))}
            </div>
        </div>
    );
}

/**
 * Same markup as WiseCart::render_totals(), with an example discount line.
 */
function Totals({ s, sample, currency, freeDelivery }) {
    const discounts = s.wc_show_discounts === 'yes';
    const discount = Number((sample.subtotal * 0.1).toFixed(currency.decimals));
    if (s.wc_show_order_subtotal !== 'yes' && !discounts && !freeDelivery) {
        return null;
    }
    return (
        <div className="wisecart-totals-list">
            {s.wc_show_order_subtotal === 'yes' && (
                <div className={`wisecart-line${discounts ? '' : ' is-total'}`}>
                    <span>Subtotal</span>
                    <span dangerouslySetInnerHTML={{ __html: sample.subtotalHtml }} />
                </div>
            )}
            {discounts && (
                <div className="wisecart-line is-saving">
                    <span>Discount (example)</span>
                    <span>{formatMoney(-discount, currency)}</span>
                </div>
            )}
            {freeDelivery && (
                <div className="wisecart-line is-saving">
                    <span>Delivery</span>
                    <span>Free</span>
                </div>
            )}
            {discounts && (
                <div className="wisecart-line is-total">
                    <span>Total</span>
                    <span>{formatMoney(sample.subtotal - discount, currency)}</span>
                </div>
            )}
        </div>
    );
}

/**
 * A transparent iframe that loads only the storefront stylesheet (includes/css/wisecart.css).
 * Inside it, the cart's fixed positioning and its 480px phone rule behave like on a real page,
 * and WordPress admin styles (such as .button) can't leak into the preview.
 */
function StoreFrame({ cssUrl, open, children }) {
    const frameRef = useRef(null);
    const [mount, setMount] = useState(null);

    // The small base style stands in for the theme: almost every theme uses border-box sizing and pads its buttons.
    const srcDoc = `<!doctype html><html><head><meta charset="utf-8"><style>*,*::before,*::after{box-sizing:border-box}html,body{margin:0;height:100%;background:transparent;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif}a{color:inherit}button,input{font:inherit}button{border:0;padding:.618em 1.41575em;line-height:1.6;cursor:pointer}</style><link rel="stylesheet" href="${cssUrl}"></head><body></body></html>`;

    useEffect(() => {
        mount?.classList.toggle('wisecart-open', open);
    }, [mount, open]);

    return (
        <>
            <iframe
                ref={frameRef}
                title="wiseCart preview"
                srcDoc={srcDoc}
                onLoad={() => setMount(frameRef.current?.contentDocument?.body || null)}
                className="absolute inset-0 w-full h-full border-0 bg-transparent"
            />
            {mount && createPortal(children, mount)}
        </>
    );
}

const Bar = ({ className = '' }) => <div className={`rounded-full bg-slate-100 ${className}`} />;

function StorePage({ isMobile }) {
    if (isMobile) {
        return (
            <div className="p-4 space-y-4">
                <div className="flex items-center justify-between pb-2 border-0 border-b border-solid border-slate-100">
                    <div className="w-5 h-3 flex flex-col justify-between">
                        <span className="w-full h-0.5 bg-slate-800 rounded-full" />
                        <span className="w-full h-0.5 bg-slate-800 rounded-full" />
                        <span className="w-3/4 h-0.5 bg-slate-800 rounded-full" />
                    </div>
                    <div className="w-7 h-7 rounded-full bg-slate-900" />
                    <div className="w-6 h-6 rounded-lg bg-slate-100" />
                </div>
                <div className="aspect-[16/9] bg-gradient-to-br from-slate-200 to-slate-100 rounded-2xl" />
                <div className="grid grid-cols-2 gap-3">
                    {[1, 2, 3, 4, 5, 6].map((i) => (
                        <div key={i} className="space-y-2">
                            <div className="aspect-square bg-gradient-to-br from-slate-200 to-slate-100 rounded-xl" />
                            <Bar className="h-2.5 w-3/4" />
                            <Bar className="h-2 w-1/2" />
                        </div>
                    ))}
                </div>
            </div>
        );
    }

    return (
        <div className="p-10">
            <div className="flex items-center justify-between mb-10">
                <div className="w-10 h-10 rounded-full bg-slate-900" />
                <div className="flex gap-10">
                    <Bar className="w-16 h-3" />
                    <Bar className="w-16 h-3" />
                    <Bar className="w-16 h-3" />
                </div>
                <div className="w-20 h-8 rounded-full bg-slate-100" />
            </div>
            <div className="flex items-center justify-between mb-8">
                <div className="space-y-2">
                    <div className="w-44 h-7 rounded-lg bg-slate-200" />
                    <Bar className="w-28 h-2.5" />
                </div>
                <div className="w-36 h-9 rounded-lg border border-solid border-slate-200" />
            </div>
            <div className="grid grid-cols-3 gap-8">
                {[1, 2, 3, 4, 5, 6].map((i) => (
                    <div key={i} className="space-y-3">
                        <div className="aspect-[4/3] bg-gradient-to-br from-slate-200 to-slate-100 rounded-2xl flex items-center justify-center">
                            <ImageIcon size={28} className="text-white" strokeWidth={1.5} />
                        </div>
                        <Bar className="h-3 w-2/3" />
                        <Bar className="h-3 w-1/3" />
                        <div className="h-9 rounded-md bg-slate-800/90" />
                    </div>
                ))}
            </div>
        </div>
    );
}

const CartIcon = () => (
    <svg className="wisecart-trigger-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
        <path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z" />
        <line x1="3" y1="6" x2="21" y2="6" />
        <path d="M16 10a4 4 0 0 1-8 0" />
    </svg>
);

const EmptyIcon = () => (
    <svg className="wisecart-empty-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1">
        <circle cx="9" cy="21" r="1" />
        <circle cx="20" cy="21" r="1" />
        <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6" />
    </svg>
);

const Header = ({ onClose, count = 0 }) => (
    <div className="wisecart-header">
        <h3 className="wisecart-title">
            Your cart
            {count > 0 && <span className="wisecart-title-count">{count} {count === 1 ? 'item' : 'items'}</span>}
        </h3>
        <button type="button" className="wisecart-close-btn" aria-label="Close cart" onClick={onClose}>
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                <line x1="18" y1="6" x2="6" y2="18" />
                <line x1="6" y1="6" x2="18" y2="18" />
            </svg>
        </button>
    </div>
);

/**
 * The cart drawer and floating button with the same markup as
 * includes/features/templates/wise-cart-content.php and WiseCart::render_cart_components().
 */
function CartMarkup({ s, sample, goals, currency, couponsEnabled, view, onOpen, onClose }) {
    const on = (key) => s[key] === 'yes';
    // Picking a design or an animation pops the button once, like adding a product does
    const [popping, setPopping] = useState(false);
    useEffect(() => {
        setPopping(false);
        const start = setTimeout(() => setPopping(true), 30);
        const stop = setTimeout(() => setPopping(false), 750);
        return () => {
            clearTimeout(start);
            clearTimeout(stop);
        };
    }, [s.wc_button_design, s.wc_button_animation]);
    const prevent = (e) => e.preventDefault();
    const count = view === 'empty' ? 0 : sample.count;
    const style = s.wc_button_style;

    let content;
    if (view === 'success') {
        // Same markup wisecart.js shows after an order is placed
        content = (
            <div className="wisecart-success-message">
                <div className="wisecart-success-icon">✓</div>
                <div className="wisecart-success-content">
                    <h3 className="wisecart-success-title">{s.wc_success_message_title}</h3>
                    <p className="wisecart-success-text">{s.wc_success_message_text}</p>
                </div>
            </div>
        );
    } else if (view === 'empty') {
        content = (
            <div className="wisecart-inner">
                <Header onClose={onClose} />
                <div className="wisecart-body wisecart-empty">
                    <EmptyIcon />
                    <h3>Your cart is empty</h3>
                    <a href="#" onClick={prevent} className="button wisecart-shop-button">Return to Shop</a>
                </div>
            </div>
        );
    } else {
        const state = goalState(goals, sample.subtotal, s);
        const freeDelivery = on('wc_show_progress_bar') && state.list.some((g) => (g.id === 'free_shipping' || g.id === 'example') && g.reached);
        const discounts = on('wc_show_discounts');
        const saved = Number((sample.subtotal * 0.1).toFixed(currency.decimals));
        content = (
            <div className="wisecart-inner">
                <Header onClose={onClose} count={count} />
                {on('wc_show_progress_bar') && <ProgressBar state={state} subtotal={sample.subtotal} currency={currency} s={s} />}
                <form className="wisecart-form" onSubmit={prevent}>
                    <div className="wisecart-body">
                        {sample.items.map((item) => (
                            <div className="wisecart-item" key={item.name}>
                                {on('wc_show_product_images') && (
                                    <div className="wisecart-item-image">
                                        <a href="#" onClick={prevent}><img src={item.image} alt="" /></a>
                                    </div>
                                )}
                                <div className="wisecart-item-details">
                                    <a href="#" onClick={prevent} className="wisecart-item-name">{item.name}</a>
                                    <div className="wisecart-item-meta">
                                        {on('wc_show_quantity_pickers') ? (
                                            <div className="wisecart-qty">
                                                <button type="button" className="wisecart-qty-btn" aria-label="One less">&minus;</button>
                                                <input type="number" className="qty wisecart-qty-input" value={item.qty} readOnly aria-label="Quantity" />
                                                <button type="button" className="wisecart-qty-btn" aria-label="One more">+</button>
                                            </div>
                                        ) : (
                                            item.qty > 1 && <span className="wisecart-item-qty">&times;{item.qty}</span>
                                        )}
                                        {on('wc_show_product_prices') && item.qty > 1 && (
                                            <span className="wisecart-item-each">
                                                <span dangerouslySetInnerHTML={{ __html: item.priceHtml }} /> each
                                            </span>
                                        )}
                                    </div>
                                </div>
                                <div className="wisecart-item-side">
                                    {on('wc_show_product_prices') && (
                                        <span className="wisecart-item-price" dangerouslySetInnerHTML={{ __html: item.lineHtml || item.priceHtml }} />
                                    )}
                                    {on('wc_show_delete_buttons') && (
                                        <a href="#" onClick={prevent} className="remove wisecart-item-remove" aria-label={`Remove ${item.name} from your cart`}>Remove</a>
                                    )}
                                </div>
                            </div>
                        ))}
                        {on('wc_show_progress_bar') && on('wc_show_suggestions') && state.next && sample.suggestions?.length > 0 && (
                            <Suggestions items={sample.suggestions} label={state.next.label} />
                        )}
                    </div>
                    <div className="wisecart-footer">
                        {couponsEnabled && on('wc_show_coupons') && (
                            <details className="wisecart-coupon-container">
                                <summary>Have a coupon?</summary>
                                <div className="wisecart-coupon-form">
                                    <input type="text" name="coupon_code" className="input-text" placeholder="Coupon code" />
                                    <button type="button" className="button wisecart-apply-coupon-btn">Apply</button>
                                </div>
                            </details>
                        )}
                        <Totals s={s} sample={sample} currency={currency} freeDelivery={freeDelivery} />
                        <div className="wisecart-actions">
                            <a href="#" onClick={prevent} className="button wisecart-checkout-button">Checkout</a>
                            {discounts ? (
                                <p className="wisecart-savings">You save {formatMoney(saved, currency)} on this order</p>
                            ) : (
                                !freeDelivery && <p className="wisecart-shipping-note">Shipping is calculated at checkout.</p>
                            )}
                            {on('wc_show_keep_shopping') && (
                                <button type="button" className="wisecart-continue-button" onClick={onClose}>Continue shopping</button>
                            )}
                        </div>
                    </div>
                </form>
            </div>
        );
    }

    return (
        <>
            <style>{`:root{
                --wc-button-bg:${isColor(s.wc_button_background) ? s.wc_button_background : '#1d1d1d'};
                --wc-icon-color:${isColor(s.wc_icon_color) ? s.wc_icon_color : '#ffffff'};
                --wc-button-radius:${parseInt(s.wc_border_radius, 10) || 0}px;
                --wc-count-bg:${isColor(s.wc_count_background) ? s.wc_count_background : '#d63638'};
                --wc-count-text:${isColor(s.wc_count_text_color) ? s.wc_count_text_color : '#ffffff'};
                --wc-checkout-bg:${isColor(s.wc_checkout_btn_background) ? s.wc_checkout_btn_background : '#28a745'};
                --wc-checkout-text:${isColor(s.wc_checkout_text_color) ? s.wc_checkout_text_color : '#ffffff'};
                --wc-continue-bg:${isColor(s.wc_continue_btn_background) ? s.wc_continue_btn_background : '#e9ecef'};
                --wc-continue-text:${isColor(s.wc_continue_btn_text_color) ? s.wc_continue_btn_text_color : '#343a40'};
            }`}</style>
            <button
                type="button"
                className={`wisecart-trigger wisecart-trigger--${s.wc_icon_position.replaceAll('_', '-')} wisecart-trigger--${style} wisecart-trigger--design-${s.wc_button_design || 'classic'} wisecart-trigger--anim-${s.wc_button_animation || 'none'}${count > 0 ? ' has-items' : ''}${popping ? ' is-popping' : ''}`}
                aria-label="Open Cart"
                onClick={onOpen}
            >
                {style !== 'text_only' && <CartIcon />}
                {style !== 'icon_only' && <span className="wisecart-trigger-text">{s.wc_button_text}</span>}
                <span className={`wisecart-trigger-count${count > 0 ? '' : ' wisecart-count-hidden'}`}>{count}</span>
            </button>
            <div id="wisecart-container" className="wisecart-container">{content}</div>
            <div className="wisecart-overlay" onClick={onClose} />
        </>
    );
}

export default function Preview({ settings, sample, goals, currency, couponsEnabled, cssUrl, device, view, onViewChange, enabled, onEnable }) {
    const isMobile = device === 'mobile';
    const hidden = settings.wc_icon_position === 'hidden';
    const open = view !== 'button';

    const stage = (
        <>
            <StorePage isMobile={isMobile} />
            {hidden ? (
                <div className="absolute inset-x-0 bottom-6 flex justify-center px-6 z-10">
                    <div className="flex items-start gap-2 max-w-md px-4 py-3 rounded-xl bg-amber-50 border border-solid border-amber-200 text-amber-700 text-xs font-bold shadow-sm">
                        <AlertCircle size={15} className="shrink-0 mt-px" />
                        <span>The cart button is hidden. wiseCart then leaves the cart drawer off your pages too, so shoppers can't open it.</span>
                    </div>
                </div>
            ) : (
                <StoreFrame cssUrl={cssUrl} open={open} key={device}>
                    <CartMarkup
                        s={settings}
                        sample={sample}
                        goals={goals}
                        currency={currency}
                        couponsEnabled={couponsEnabled}
                        view={view}
                        onOpen={() => onViewChange('cart')}
                        onClose={() => onViewChange('button')}
                    />
                </StoreFrame>
            )}
        </>
    );

    return (
        <div className="relative flex-1 flex justify-center items-start p-6 sm:p-8 pt-2">
            {!enabled && (
                <div className="absolute inset-0 z-50 flex items-center justify-center backdrop-blur-[2px] bg-slate-900/10">
                    <div className="bg-white/90 backdrop-blur-md p-8 rounded-3xl shadow-2xl border border-solid border-white flex flex-col items-center gap-4 max-w-sm text-center wct-fade-in">
                        <div className="w-16 h-16 rounded-2xl bg-amber-500/10 text-amber-500 flex items-center justify-center">
                            <AlertCircle size={32} />
                        </div>
                        <h3 className="m-0 text-xl font-black text-[#0F172A] tracking-tight">wiseCart Is Off</h3>
                        <p className="m-0 text-slate-500 text-xs font-medium leading-relaxed">
                            Shoppers get the regular WooCommerce cart. Turn wiseCart on to show the side cart.
                        </p>
                        <button
                            type="button"
                            onClick={onEnable}
                            className="w-full py-3 bg-emerald-600 hover:bg-emerald-700 text-white font-bold rounded-xl shadow-lg shadow-emerald-200 transition-all active:scale-95 text-xs"
                        >
                            Turn On wiseCart
                        </button>
                    </div>
                </div>
            )}

            {isMobile ? (
                <div className="w-[375px] max-w-full bg-slate-900 rounded-[44px] p-3 shadow-[0_25px_60px_rgba(0,0,0,0.3)] border-4 border-solid border-slate-800 flex flex-col my-2">
                    <div className="px-5 pt-1 pb-2 flex items-center justify-between text-white text-[11px] font-semibold select-none">
                        <span>9:41</span>
                        <div className="w-20 h-4 bg-black rounded-full flex items-center justify-center">
                            <div className="w-2 h-2 rounded-full bg-slate-800 ml-auto mr-1.5" />
                        </div>
                        <div className="flex items-center gap-1 text-[10px] opacity-80">
                            <span>5G</span>
                            <span>100%</span>
                        </div>
                    </div>
                    <div className="bg-white rounded-[32px] overflow-hidden flex flex-col">
                        <div className="bg-slate-100 px-3 py-1.5 border-0 border-b border-solid border-slate-200">
                            <div className="bg-white h-6 rounded-full flex items-center px-3 gap-2 border border-solid border-slate-200 text-[10px] text-slate-600 font-medium justify-center">
                                <Search size={10} className="text-slate-400" />
                                <span>mysite.com/shop</span>
                            </div>
                        </div>
                        <div className="relative h-[680px] overflow-hidden">{stage}</div>
                        <div className="py-2 bg-white flex justify-center">
                            <div className="w-28 h-1 bg-slate-300 rounded-full" />
                        </div>
                    </div>
                </div>
            ) : (
                <div className="w-full max-w-[1100px] bg-white rounded-3xl shadow-[0_20px_50px_rgba(0,0,0,0.12)] border border-solid border-slate-200 overflow-hidden flex flex-col">
                    <div className="bg-[#F8FAFC] px-6 py-2.5 border-0 border-b border-solid border-slate-200 flex items-center gap-4 shrink-0">
                        <div className="flex gap-2">
                            <div className="w-2.5 h-2.5 rounded-full bg-[#FF5F57]" />
                            <div className="w-2.5 h-2.5 rounded-full bg-[#FFBD2E]" />
                            <div className="w-2.5 h-2.5 rounded-full bg-[#28C840]" />
                        </div>
                        <div className="flex-1 max-w-3xl mx-auto bg-white h-7 rounded-lg flex items-center px-4 gap-3 border border-solid border-slate-200/60 shadow-sm">
                            <Search size={12} className="text-slate-300" />
                            <span className="text-[11px] font-medium text-slate-500 tracking-tight">mysite.com/shop</span>
                        </div>
                    </div>
                    <div className="relative h-[760px] overflow-hidden">{stage}</div>
                </div>
            )}
        </div>
    );
}
