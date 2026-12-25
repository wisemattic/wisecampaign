import React from 'react'
import ReactDOM from 'react-dom/client'
import App from './App.jsx'
import { exposeHost } from '../../shared/extensions.js'
import './index.css'

// wiseCampaign Pro's options render inside this app, with this React
exposeHost('wise-sales-notification')

const rootElement = document.getElementById('wise-sales-notification-app')
if (rootElement) {
    ReactDOM.createRoot(rootElement).render(
        <React.StrictMode>
            <App />
        </React.StrictMode>,
    )
}
