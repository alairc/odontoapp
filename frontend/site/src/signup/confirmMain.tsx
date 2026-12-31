import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { createSiteApi } from '../api';
import { ConfirmPage, readLink } from './ConfirmPage';

const root = document.getElementById('root');

if (root !== null) {
  createRoot(root).render(
    <StrictMode>
      <ConfirmPage api={createSiteApi()} link={readLink(window.location.hash)} />
    </StrictMode>,
  );
}
