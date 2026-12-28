import { formatPhone } from "./input-formatters";
import { formErrorMessage, submitFormAsJson } from "./form-submit";
import { pushLeadGenerated } from "./lead-tracking";

interface EstimatorConfig {
  range: { min: number; max: number };
  format: { locale: string; currency: string };
  modal: {
    submitLabel: string;
    submittingLabel: string;
    missingEmailMessage: string;
    errorMessage: string;
  };
  calculation: {
    energyTariff: number;
    annualTariffIncrease: number;
    annualPeriods: number;
    residualBill: {
      threshold: number;
      upToThreshold: number;
      aboveThreshold: number;
    };
    productivityPerKwp: number;
    modulePowerKwp: number;
    allowedModuleCounts: number[];
    inverterSizingRatio: number;
    inverterSizesKw: number[];
    microinverter: {
      maxModules: number;
      kits: MicroinverterKit[];
    };
    pricing: {
      baseYear: number;
      annualIncrease: number;
      roundingStep: number;
      standard: PricePoint[];
      large: PricePoint[];
    };
    serviceArea: {
      originCity: string;
      otherCitiesNotice: string;
    };
    monthlySuffix: string;
    projectPrefix: string;
    annualPrefix: string;
    annualSuffix: string;
    primaryMetricUnit: string;
    powerUnit: string;
    moduleUnit: string;
    supportingOptionPrefix: string;
    microinverterSingular: string;
    microinverterPlural: string;
    multipleInvertersConnector: string;
    inverterPowerUnit: string;
  };
  contactTargetSelector: string;
}

interface PricePoint {
  modules: number;
  price: number;
}

interface MicroinverterKit extends PricePoint {
  microinverters: number;
}

interface MicroinverterPlan {
  price: number;
  microinverters: number;
}

const updateRangeFill = (range: HTMLInputElement) => {
  const min = Number(range.min);
  const max = Number(range.max);
  const progress = ((Number(range.value) - min) / (max - min)) * 100;
  range.style.setProperty("--range-progress", `${progress}%`);
};

const roundUpToStep = (value: number, step = 1) => Math.ceil(value / step) * step;

const buildMicroinverterPlan = (
  requiredModules: number,
  kits: MicroinverterKit[],
): MicroinverterPlan => {
  const selectedKit = [...kits]
    .sort((first, second) => first.modules - second.modules)
    .find((kit) => kit.modules >= requiredModules);
  if (!selectedKit) throw new Error("Não há um kit de microinversor compatível.");

  return {
    price: selectedKit.price,
    microinverters: selectedKit.microinverters,
  };
};

const interpolatePrice = (points: PricePoint[], modules: number, roundingStep: number) => {
  const sortedPoints = [...points].sort((first, second) => first.modules - second.modules);
  if (sortedPoints.length === 0) return 0;
  if (sortedPoints.length === 1) return sortedPoints[0].price;

  let lower = sortedPoints[0];
  let upper = sortedPoints[1];

  if (modules >= sortedPoints.at(-1)!.modules) {
    lower = sortedPoints.at(-2)!;
    upper = sortedPoints.at(-1)!;
  } else {
    for (let index = 1; index < sortedPoints.length; index += 1) {
      if (modules <= sortedPoints[index].modules) {
        lower = sortedPoints[index - 1];
        upper = sortedPoints[index];
        break;
      }
    }
  }

  const interval = upper.modules - lower.modules;
  const progress = interval === 0 ? 0 : (modules - lower.modules) / interval;
  return roundUpToStep(
    lower.price + (upper.price - lower.price) * progress,
    roundingStep,
  );
};

document.querySelectorAll<HTMLElement>("[data-estimator-instance]").forEach((instance) => {
  const configElement = instance.querySelector<HTMLScriptElement>("[data-estimator-config]");
  if (!configElement?.textContent) return;
  const config = JSON.parse(configElement.textContent) as EstimatorConfig;
  const bar = instance.querySelector<HTMLFormElement>("[data-estimator-bar]");
  const range = bar?.querySelector<HTMLInputElement>('input[type="range"]');
  const valueInput = bar?.querySelector<HTMLInputElement>('input[type="number"]');
  const modal = instance.querySelector<HTMLDialogElement>("[data-estimator-modal]");
  const modalRange = modal?.querySelector<HTMLInputElement>("[data-estimator-modal-range]");
  const modalValue = modal?.querySelector<HTMLInputElement>("[data-estimator-modal-value]");
  const leadForm = modal?.querySelector<HTMLFormElement>("[data-estimator-lead-form]");
  const results = modal?.querySelector<HTMLElement>("[data-estimator-results]");
  const status = modal?.querySelector<HTMLElement>("[data-estimator-status]");
  const submitButton = modal?.querySelector<HTMLButtonElement>("[data-estimator-submit]");
  const hiddenValue = modal?.querySelector<HTMLInputElement>("[data-estimator-hidden-value]");
  const hiddenMonthly = modal?.querySelector<HTMLInputElement>("[data-estimator-hidden-monthly]");
  const hiddenGeneration = modal?.querySelector<HTMLInputElement>("[data-estimator-hidden-generation]");
  const hiddenPower = modal?.querySelector<HTMLInputElement>("[data-estimator-hidden-power]");
  const hiddenModules = modal?.querySelector<HTMLInputElement>("[data-estimator-hidden-modules]");
  const hiddenInverter = modal?.querySelector<HTMLInputElement>("[data-estimator-hidden-inverter]");
  const hiddenProject = modal?.querySelector<HTMLInputElement>("[data-estimator-hidden-project]");
  const hiddenServiceArea = modal?.querySelector<HTMLInputElement>("[data-estimator-hidden-service-area]");
  const monthlyResult = modal?.querySelector<HTMLElement>("[data-estimator-monthly-result]");
  const currentValue = modal?.querySelector<HTMLElement>("[data-estimator-current-value]");
  const projectTotal = modal?.querySelector<HTMLElement>("[data-estimator-project-total]");
  const annualResult = modal?.querySelector<HTMLElement>("[data-estimator-annual-result]");

  if (!bar || !range || !valueInput || !modal || !modalRange || !modalValue || !leadForm || !results || !status || !submitButton || !hiddenValue || !hiddenMonthly || !hiddenGeneration || !hiddenPower || !hiddenModules || !hiddenInverter || !hiddenProject || !hiddenServiceArea || !monthlyResult || !currentValue || !projectTotal || !annualResult) return;

  const result = (key: string) =>
    modal.querySelector<HTMLElement>(`[data-estimator-result-key="${key}"]`);
  const primaryMetric = result("primaryMetric");
  const secondaryMetric = result("secondaryMetric");
  const itemCount = result("itemCount");
  const supportingOption = result("supportingOption");
  const annualTotal = result("annualTotal");
  if (!primaryMetric || !secondaryMetric || !itemCount || !supportingOption || !annualTotal) return;

  const formatCurrency = (value: number) =>
    new Intl.NumberFormat(config.format.locale, {
      style: "currency",
      currency: config.format.currency,
      maximumFractionDigits: 0,
    }).format(value);
  const formatNumber = (value: number, maximumFractionDigits = 0) =>
    new Intl.NumberFormat(config.format.locale, { maximumFractionDigits }).format(value);

  const syncValue = (rawValue: number) => {
    const value = Math.min(Math.max(rawValue || config.range.min, config.range.min), config.range.max);
    const rules = config.calculation;
    const residualValue = value <= rules.residualBill.threshold
      ? rules.residualBill.upToThreshold
      : rules.residualBill.aboveThreshold;
    const monthlyEstimate = Math.max(0, value - residualValue);
    const monthlyTariffGrowth = Math.pow(
      1 + rules.annualTariffIncrease,
      1 / rules.annualPeriods,
    );
    const annualEstimate = Array.from(
      { length: rules.annualPeriods },
      (_, period) => monthlyEstimate * Math.pow(monthlyTariffGrowth, period),
    ).reduce((total, periodEstimate) => total + periodEstimate, 0);
    const requiredGeneration = monthlyEstimate / rules.energyTariff;
    const rawModuleCount = Math.max(
      1,
      Math.ceil(requiredGeneration / rules.productivityPerKwp / rules.modulePowerKwp),
    );
    const sortedModuleCounts = [...rules.allowedModuleCounts].sort((first, second) => first - second);
    const count = sortedModuleCounts.find((allowedCount) => allowedCount >= rawModuleCount)
      ?? sortedModuleCounts.at(-1)
      ?? rawModuleCount;
    const usesMicroinverter = count <= rules.microinverter.maxModules;
    const microinverterPlan = usesMicroinverter
      ? buildMicroinverterPlan(count, rules.microinverter.kits)
      : null;
    const finalMetric = count * rules.modulePowerKwp;
    const systemGeneration = Math.ceil(finalMetric * rules.productivityPerKwp);

    let baseProjectEstimate = 0;
    if (microinverterPlan) {
      baseProjectEstimate = microinverterPlan.price;
    } else if (count <= rules.pricing.standard.at(-1)!.modules) {
      baseProjectEstimate = interpolatePrice(
        rules.pricing.standard,
        count,
        rules.pricing.roundingStep,
      );
    } else {
      baseProjectEstimate = interpolatePrice(
        rules.pricing.large,
        count,
        rules.pricing.roundingStep,
      );
    }
    const pricingYearsElapsed = Math.max(0, new Date().getFullYear() - rules.pricing.baseYear);
    const projectEstimate = roundUpToStep(
      baseProjectEstimate * Math.pow(1 + rules.pricing.annualIncrease, pricingYearsElapsed),
      rules.pricing.roundingStep,
    );

    let inverterDescription = "";
    if (microinverterPlan) {
      inverterDescription = `${microinverterPlan.microinverters} ${
        microinverterPlan.microinverters === 1
          ? rules.microinverterSingular
          : rules.microinverterPlural
      } — ${formatNumber(finalMetric, 2)}${rules.powerUnit}`;
    } else {
      const requiredInverterPower = Math.ceil(finalMetric / rules.inverterSizingRatio);
      const largestInverter = rules.inverterSizesKw.at(-1)!;
      if (requiredInverterPower <= largestInverter) {
        const inverterPower = rules.inverterSizesKw.find(
          (availablePower) => availablePower >= requiredInverterPower,
        ) ?? largestInverter;
        inverterDescription = `${rules.supportingOptionPrefix}${formatNumber(inverterPower, 1)}${rules.inverterPowerUnit}`;
      } else {
        const inverterCount = Math.ceil(requiredInverterPower / largestInverter);
        inverterDescription = `${rules.supportingOptionPrefix}${inverterCount}${rules.multipleInvertersConnector}${formatNumber(
          largestInverter,
          1,
        )}${rules.inverterPowerUnit}`;
      }
    }

    range.value = String(value);
    valueInput.value = String(value);
    modalRange.value = String(value);
    modalValue.value = String(value);
    updateRangeFill(range);
    updateRangeFill(modalRange);
    monthlyResult.textContent = `${formatCurrency(monthlyEstimate)}${rules.monthlySuffix}`;
    currentValue.textContent = formatCurrency(value);
    projectTotal.textContent = `${rules.projectPrefix}${formatCurrency(projectEstimate)}`;
    annualResult.textContent = `${rules.annualPrefix}${formatCurrency(Math.ceil(annualEstimate))}${rules.annualSuffix}`;
    primaryMetric.textContent = `${formatNumber(systemGeneration)}${rules.primaryMetricUnit}`;
    secondaryMetric.textContent = `${formatNumber(finalMetric, 1)}${rules.powerUnit}`;
    itemCount.textContent = `${count}${rules.moduleUnit}`;
    supportingOption.textContent = inverterDescription;
    annualTotal.textContent = formatCurrency(Math.ceil(annualEstimate));
    hiddenValue.value = formatCurrency(value);
    hiddenMonthly.value = formatCurrency(monthlyEstimate);
    hiddenGeneration.value = `${formatNumber(systemGeneration)}${rules.primaryMetricUnit}`;
    hiddenPower.value = `${formatNumber(finalMetric, 2)}${rules.powerUnit}`;
    hiddenModules.value = `${count}${rules.moduleUnit}`;
    hiddenInverter.value = inverterDescription;
    hiddenProject.value = projectTotal.textContent ?? formatCurrency(projectEstimate);
    hiddenServiceArea.value = rules.serviceArea.otherCitiesNotice;
  };

  const syncFromInput = (input: HTMLInputElement) => {
    const value = Number(input.value);
    if (Number.isFinite(value)) syncValue(value);
  };

  const closeModal = () => modal.close();
  modal.querySelector("[data-estimator-close]")?.addEventListener("click", closeModal);
  modal.querySelector("[data-estimator-contact]")?.addEventListener("click", closeModal);
  modal.addEventListener("click", (event) => {
    if (event.target === modal) closeModal();
  });

  modal.querySelector<HTMLInputElement>("[data-estimator-phone]")?.addEventListener("input", (event) => {
    const input = event.currentTarget as HTMLInputElement;
    input.value = formatPhone(input.value);
  });

  syncValue(Number(valueInput.value));
  range.addEventListener("input", () => syncValue(Number(range.value)));
  valueInput.addEventListener("input", () => syncFromInput(valueInput));
  modalRange.addEventListener("input", () => syncValue(Number(modalRange.value)));
  modalValue.addEventListener("input", () => syncFromInput(modalValue));

  bar.addEventListener("submit", (event) => {
    event.preventDefault();
    const value = Math.min(Math.max(Number(valueInput.value) || config.range.min, config.range.min), config.range.max);
    leadForm.reset();
    syncValue(value);
    status.className = "mt-4 hidden rounded-xl p-4 text-sm font-bold";
    results.classList.add("hidden");
    leadForm.classList.remove("hidden");
    modal.showModal();

    const contactTarget = document.querySelector<HTMLInputElement>(config.contactTargetSelector);
    if (contactTarget) {
      contactTarget.value = String(value);
      contactTarget.dispatchEvent(new Event("input", { bubbles: true }));
    }
  });

  leadForm.addEventListener("submit", async (event) => {
    event.preventDefault();
    if (leadForm.dataset.submitting === "true") return;

    const endpoint = leadForm.dataset.endpoint;
    if (!endpoint) return;
    status.className = "mt-4 hidden rounded-xl p-4 text-sm font-bold";

    leadForm.dataset.submitting = "true";
    leadForm.setAttribute("aria-busy", "true");
    submitButton.disabled = true;
    submitButton.textContent = config.modal.submittingLabel;
    try {
      syncValue(Number(modalValue.value));
      const formData = new FormData(leadForm);
      await submitFormAsJson(leadForm, endpoint);
      pushLeadGenerated({
        formType: leadForm.dataset.formType ?? "simulador_economia",
        nome: String(formData.get("nome") ?? "").trim(),
        telefone: String(formData.get("whatsapp") ?? "").trim(),
        cidade: String(formData.get("cidade") ?? "").trim(),
      });
      leadForm.classList.add("hidden");
      results.classList.remove("hidden");
    } catch (error) {
      status.textContent = formErrorMessage(error, config.modal.errorMessage);
      status.classList.remove("hidden");
      status.classList.add("bg-red-100", "text-red-900");
    } finally {
      submitButton.disabled = false;
      submitButton.textContent = config.modal.submitLabel;
      delete leadForm.dataset.submitting;
      leadForm.removeAttribute("aria-busy");
    }
  });
});
