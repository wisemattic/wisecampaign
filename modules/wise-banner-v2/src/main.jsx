import React from 'react'
import ReactDOM from 'react-dom/client'
import App from './App.jsx'
import { exposeHost } from '../../shared/extensions.js'
import './index.css'

// wiseCampaign Pro's designs render inside this app (editor and storefront), with this React
exposeHost('wise-banner-v2')

const render = () => {
    const rootElement = document.getElementById('wise-banner-v2-app');
    if (rootElement) {
        ReactDOM.createRoot(rootElement).render(
            <React.StrictMode>
                <App />
            </React.StrictMode>,
        )
    }
}

// Module scripts run in order before DOMContentLoaded, so waiting for it lets an add-on script
// that loads after this one register first: a Pro design then shows without a flash of the basic one.
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', render, { once: true })
} else {
    render()
}
