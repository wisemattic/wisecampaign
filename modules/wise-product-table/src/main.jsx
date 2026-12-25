import React from 'react'
import ReactDOM from 'react-dom/client'
import App from './App.jsx'
import './index.css'
import { exposeHost } from '../../shared/extensions.js'

// wiseCampaign Pro's table options render inside this app, with this app's React
exposeHost('wise-product-table')

const rootElement = document.getElementById('wise-product-table-app')
if (rootElement) {
    ReactDOM.createRoot(rootElement).render(
        <React.StrictMode>
            <App />
        </React.StrictMode>,
    )
}
