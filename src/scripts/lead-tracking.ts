interface LeadGeneratedPayload {
  formType: string;
  nome: string;
  telefone: string;
  cidade: string;
}

declare global {
  interface Window {
    dataLayer?: Array<Record<string, unknown>>;
  }
}

export const pushLeadGenerated = ({
  formType,
  nome,
  telefone,
  cidade,
}: LeadGeneratedPayload) => {
  window.dataLayer = window.dataLayer ?? [];
  window.dataLayer.push({
    event: "lead_gerado",
    form_type: formType,
    nome,
    telefone,
    cidade,
  });
};
