import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { createSiteApi } from '../api';
import { SignupPage } from './SignupPage';

const root = document.getElementById('root');

if (root !== null) {
  createRoot(root).render(
    <StrictMode>
      <SignupPage api={createSiteApi()} initialPlan={new URLSearchParams(window.location.search).get('plano')} />
    </StrictMode>,
  );
}
