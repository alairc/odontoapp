import type { SitePlan } from '@odontoapp/api-client';
import { loadPlans, type SiteApi } from './api';
import { limitTexts, periodText, priceText } from './plans';

function part(root: ParentNode, name: string): HTMLElement {
  const element = root.querySelector<HTMLElement>(`[data-${name}]`);

  if (element === null) {
    throw new Error(`Falta data-${name} na página.`);
  }

  return element;
}

function planCard(template: HTMLTemplateElement, plan: SitePlan): DocumentFragment {
  const card = template.content.cloneNode(true) as DocumentFragment;
  const limits = part(card, 'plan-limits');
  const limit = part(limits, 'plan-limit');

  part(card, 'plan-name').textContent = plan.name;
  part(card, 'plan-price').textContent = priceText(plan.price_cents);
  part(card, 'plan-period').textContent = periodText(plan.billing_period);

  const description = part(card, 'plan-description');
  description.textContent = plan.description;
  description.hidden = plan.description.trim() === '';

  limits.replaceChildren(
    ...limitTexts(plan).map((text) => {
      const item = limit.cloneNode(true) as HTMLElement;
      part(item, 'plan-limit-text').textContent = text;

      return item;
    }),
  );

  const link = part(card, 'plan-link') as HTMLAnchorElement;
  link.href = `/cadastro?plano=${encodeURIComponent(plan.plan_id)}`;
  link.setAttribute('aria-label', `Começar o teste grátis no plano ${plan.name}`);

  return card;
}

/**
 * The home is static HTML; only the plans and the e-mail of the support come
 * from the API (RN-ASS-003). The markup of a card is the <template> of the page.
 */
export async function fillHome(page: Document, api: SiteApi): Promise<void> {
  const status = part(page, 'plans-status');

  try {
    const { data: plans, meta } = await loadPlans(api);
    const template = page.querySelector<HTMLTemplateElement>('#plan-card');

    if (template === null) {
      throw new Error('Falta o modelo do cartão de plano.');
    }

    part(page, 'plans').replaceChildren(...plans.map((plan) => planCard(template, plan)));
    status.textContent = plans.length === 0 ? 'Nenhum plano aberto para cadastro no momento.' : '';
    status.hidden = plans.length > 0;

    if (meta.support_email !== null) {
      for (const link of page.querySelectorAll<HTMLAnchorElement>('[data-support-link]')) {
        link.href = `mailto:${meta.support_email}`;
        link.textContent = meta.support_email;
      }

      for (const box of page.querySelectorAll<HTMLElement>('[data-support]')) {
        box.hidden = false;
      }
    }
  } catch {
    status.textContent = 'Não foi possível carregar os planos agora. Recarregue a página para tentar de novo.';
    status.setAttribute('role', 'alert');
  }
}
