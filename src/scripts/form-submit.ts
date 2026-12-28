const createSubmissionId = (): string => {
  const cryptoApi = globalThis.crypto;
  if (typeof cryptoApi?.randomUUID === "function") {
    return cryptoApi.randomUUID();
  }

  if (typeof cryptoApi?.getRandomValues === "function") {
    const bytes = cryptoApi.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;
    const hex = Array.from(bytes, (byte) => byte.toString(16).padStart(2, "0")).join("");
    return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
  }

  return `${Date.now().toString(36)}-${Math.random().toString(36).slice(2)}`;
};

export class FormSubmissionError extends Error {}

export const formErrorMessage = (error: unknown, fallback: string): string =>
  error instanceof FormSubmissionError ? error.message : fallback;

const failureMessage = (status: number): string => {
  if (status === 422 || status === 400) return "Confira os dados preenchidos e tente novamente.";
  if (status === 409) return "Não foi possível confirmar seu cadastro. Fale com nossa equipe pelo WhatsApp.";
  if (status === 429) return "Recebemos muitas tentativas. Aguarde um pouco antes de tentar novamente.";
  if (status === 403) return "O envio foi bloqueado. Atualize a página ou fale com nossa equipe pelo WhatsApp.";
  return "O envio está temporariamente indisponível. Tente novamente em alguns instantes ou fale conosco pelo WhatsApp.";
};

export const submitFormAsJson = async (form: HTMLFormElement, endpoint: string) => {
  const submissionId = form.dataset.submissionId ?? createSubmissionId();
  form.dataset.submissionId = submissionId;
  const payload = {
    ...Object.fromEntries(new FormData(form).entries()),
    _form_type: form.dataset.formType ?? "lead",
    _submission_id: submissionId,
  };
  let response: Response;
  try {
    response = await fetch(endpoint, {
      method: "POST",
      headers: {
        Accept: "application/json",
        "Content-Type": "application/json",
      },
      body: JSON.stringify(payload),
    });
  } catch {
    throw new FormSubmissionError("Não foi possível conectar ao servidor. Verifique sua conexão ou fale conosco pelo WhatsApp.");
  }

  const result = await response.json().catch(() => null);
  if (!response.ok || result?.ok !== true) {
    const message = result?.ok === false && typeof result.message === "string"
      && result.message.trim().length > 0 && result.message.length <= 300
      && !/[\x00-\x1F\x7F]/.test(result.message)
      ? result.message.trim()
      : response.ok
        ? "Não foi possível confirmar o recebimento. Fale com nossa equipe pelo WhatsApp antes de tentar novamente."
        : failureMessage(response.status);
    throw new FormSubmissionError(message);
  }
  delete form.dataset.submissionId;
};
