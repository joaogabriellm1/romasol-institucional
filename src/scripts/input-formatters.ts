const formatNationalPhone = (digits: string) => {
  if (digits.length <= 2) return digits ? `(${digits}` : "";
  if (digits.length <= 6) return `(${digits.slice(0, 2)}) ${digits.slice(2)}`;
  const splitAt = digits.length > 10 ? 7 : 6;
  return `(${digits.slice(0, 2)}) ${digits.slice(2, splitAt)}-${digits.slice(splitAt)}`;
};

export const formatPhone = (value: string) => {
  const hasExplicitCountryCode = value.trimStart().startsWith("+");
  const digits = value.replace(/\D/g, "").slice(0, 13);

  if (hasExplicitCountryCode) {
    const countryCode = digits.slice(0, 2);
    const nationalNumber = digits.slice(2, 13);
    if (!countryCode) return "+";
    if (!nationalNumber) return `+${countryCode}`;
    return `+${countryCode} ${formatNationalPhone(nationalNumber)}`;
  }

  const hasBrazilCountryCode = digits.startsWith("55") && digits.length > 11;
  if (hasBrazilCountryCode) {
    return `+55 ${formatNationalPhone(digits.slice(2, 13))}`;
  }

  return formatNationalPhone(digits.slice(0, 11));
};

export const formatCurrencyInput = (value: string) => {
  const digits = value.replace(/\D/g, "");
  if (!digits) return "";
  const amount = Number(digits) / 100;
  return `R$ ${new Intl.NumberFormat("pt-BR", {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  }).format(amount)}`;
};
