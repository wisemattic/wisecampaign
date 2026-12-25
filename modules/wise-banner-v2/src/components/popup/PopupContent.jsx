import React from 'react';
import ClassicPopup from './ClassicPopup';

const CLASSIC_POPUP_WIDTH = 440;

// Seasonal designs come from wiseCampaign Pro (`seasonal`: its packs, Popup card and width);
// without it a seasonal template shows the classic card.
const seasonalCard = (config, seasonal) => (seasonal && seasonal.packs && seasonal.packs[config.layout] ? seasonal.Popup : null);

export const getPopupWidth = (config, seasonal) => (seasonalCard(config, seasonal) ? seasonal.popupWidth : CLASSIC_POPUP_WIDTH);

/** Picks the popup card that matches the template's banner design. */
const PopupContent = ({ seasonal = null, ...props }) => {
    const Card = seasonalCard(props.config, seasonal) || ClassicPopup;
    return <Card {...props} />;
};

export default PopupContent;
