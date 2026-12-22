import { AutoComplete } from "../../utils/AutoComplete.js";
import { FetchManager } from "../../api/FetchManager.js";
import { setupConfirmationButtons } from "../../utils/ui/boutonConfirmUtils.js";

/**=====================================================
 * POPUP MODIFICATION INFO CLIENT (fiche détail DIT)
 *======================================================*/
const NUM_CLIENT_INTERNE = "1";
const NOM_CLIENT_INTERNE = "SCOMAT LTEE";

const form = document.querySelector("#form-info-client");
const numClientInput = document.querySelector("#ic-numeroClient");
const nomClientInput = document.querySelector("#ic-nomClient");
const blocDebiteur = document.querySelector("#ic-bloc-debiteur");
const alerteDebiteur = document.querySelector("#ic-alerte-debiteur");
const agenceSelect = document.querySelector("#ic-agenceDebiteur");
const serviceSelect = document.querySelector("#ic-serviceDebiteur");

const clientInitial = form.dataset.clientInitial.trim();
const agences = JSON.parse(form.dataset.agences);
const fetchManager = new FetchManager();

function remplirServices(agenceId, serviceId = "") {
  serviceSelect.length = 1; // garde l'option vide
  const agence = agences.find((a) => String(a.id) === String(agenceId));
  (agence ? agence.services : []).forEach((s) => serviceSelect.add(new Option(s.libelle, s.id)));
  serviceSelect.value = serviceId;
}

function majDebiteur() {
  const numClient = numClientInput.value.trim();
  const estInterne = numClient === NUM_CLIENT_INTERNE;

  blocDebiteur.style.display = estInterne ? "" : "none";
  agenceSelect.required = estInterne;
  serviceSelect.required = estInterne;

  // client 1 : débiteur pré-rempli seulement si la DIT était déjà sur le client 1, sinon vide à choisir
  const initialEstInterne = clientInitial === NUM_CLIENT_INTERNE;
  if (estInterne && initialEstInterne) {
    agenceSelect.value = agenceSelect.dataset.initial;
    remplirServices(agenceSelect.dataset.initial, serviceSelect.dataset.initial);
  } else {
    agenceSelect.value = "";
    remplirServices("");
  }

  // client initial 1 ou vide remplacé par un autre client : le débiteur sera vidé
  const changeVersExterne = (initialEstInterne || clientInitial === "") && numClient !== clientInitial && !estInterne;
  alerteDebiteur.style.display = changeVersExterne ? "" : "none";

  if (estInterne) nomClientInput.value = NOM_CLIENT_INTERNE;
}

agenceSelect.addEventListener("change", () => remplirServices(agenceSelect.value));

/** Téléphone (Maurice) : chiffres seulement, espaces automatiques, mobile 5712 3456 / fixe 208 1234 */
const numTelInput = document.querySelector("#ic-numeroTel");
function formaterTel(valeur) {
  const c = valeur.replace(/\D/g, "").slice(0, 16);
  const coupure = c.startsWith("5") ? 4 : 3; // mobile 8 chiffres commence par 5, fixe 7 chiffres
  return [c.slice(0, coupure), c.slice(coupure, coupure + 4), c.slice(coupure + 4)].filter(Boolean).join(" ");
}
numTelInput.addEventListener("input", () => (numTelInput.value = formaterTel(numTelInput.value)));

numClientInput.addEventListener("input", () => {
  nomClientInput.value = "";
  majDebiteur();
});

new AutoComplete({
  inputElement: numClientInput,
  suggestionContainer: document.querySelector("#ic-suggestion-numClient"),
  loaderElement: document.querySelector("#ic-loader-numClient"),
  debounceDelay: 300,
  lazyLoad: true,
  fetchDataCallback: () => fetchManager.get("api/autocomplete/all-client"),
  displayItemCallback: (item) => `${item.num_client} - ${item.nom_client}`,
  onSelectCallback: (item) => {
    numClientInput.value = String(item.num_client).trim();
    nomClientInput.value = item.nom_client;
    majDebiteur();
  },
  itemToStringCallback: (item) => `${item.num_client} - ${item.nom_client}`,
});

// form.submit() de la confirmation saute la validation HTML (e-mail, téléphone) : on la fait avant
document.querySelector("#ic-btn-modifier").addEventListener("click", (e) => {
  if (!form.reportValidity()) {
    e.preventDefault();
    e.stopImmediatePropagation();
  }
});
setupConfirmationButtons();

// remet la popup à l'état enregistré à chaque ouverture (après un "Annuler")
document.querySelector("#modal-info-client").addEventListener("show.bs.modal", () => {
  form.reset();
  numTelInput.value = formaterTel(numTelInput.value);
  majDebiteur();
});
