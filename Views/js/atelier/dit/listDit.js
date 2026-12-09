import { baseUrl } from "../../utils/config.js";
import { AutoComplete } from "../../utils/AutoComplete.js";
import {
  configDocSoumisDwModal,
  configCloturDit,
} from "./config/listDitConfig.js";
import {
  docSoumisModalHidden,
  docSoumisModalShow,
} from "./fonctionUtils/fonctionListDit.js";
import {
  toUppercase,
  allowOnlyNumbers,
  limitInputLength,
} from "../../utils/inputUtils.js";
import {
  toggleSpinner,
  affichageOverlay,
  affichageSpinner,
} from "../../utils/ui/uiSpinnerUtils.js";
import { FetchManager } from "../../api/FetchManager.js";
import { filterServiceByAgence } from "../../utils/agenceService/filterServiceByAgence.js";

// Instanciation de FetchManager avec la base URL
const fetchManager = new FetchManager();

const clientInput = document.querySelector("#dit_search_client");

document.addEventListener("DOMContentLoaded", (event) => {
  /**===========================================================================
   * Configuration des agences et services
   *===========================================================================*/

  filterServiceByAgence({
    agenceSelector: "#dit_search_agenceEmetteur",
    serviceSelector: "#dit_search_serviceEmetteur",
  });

  filterServiceByAgence({
    agenceSelector: "#dit_search_agenceDebiteur",
    serviceSelector: "#dit_search_serviceDebiteur",
  });

  /**=======================================
   * Docs à intégrer dans DW MODAL
   * ======================================*/

  configDocSoumisDwModal.docDansDwModal.addEventListener(
    "show.bs.modal",
    docSoumisModalShow
  );

  // Gestionnaire pour la fermeture du modal
  configDocSoumisDwModal.docDansDwModal.addEventListener(
    "hidden.bs.modal",
    docSoumisModalHidden
  );

  /**====================================================
   * MISE EN MAJUSCULE
   *=================================================*/
  const numDitSearchInput = document.querySelector("#dit_search_numDit");
  numDitSearchInput.addEventListener("input", () => {
    toUppercase(numDitSearchInput);
    limitInputLength(numDitSearchInput, 11);
  });

  /**===========================================
   * SEULMENT DES CHIFFRES
   *============================================*/
  const numOrSearchInput = document.querySelector("#dit_search_numOr");
  const numDevisSearchInput = document.querySelector("#dit_search_numDevis");
  numOrSearchInput.addEventListener("input", () => {
    allowOnlyNumbers(numOrSearchInput);
    limitInputLength(numOrSearchInput, 8);
  });
  numDevisSearchInput.addEventListener("input", () => {
    allowOnlyNumbers(numDevisSearchInput);
    limitInputLength(numDevisSearchInput, 8);
  });

  allowOnlyNumbers(numDevisSearchInput);

  /**========================================
   * AUTOCOMPLETE CLient
   *===========================================*/

  async function fetchClients() {
    const url = clientInput.getAttribute("data-autocomplete-url");
    const result = await fetchManager.get(url);
    return result;
  }

  function displayClients(item) {
    return `${item.num_client} - ${item.nom_client}`;
  }

  function onSelectClients(item) {
    clientInput.value = item.nom_client;
  }

  //Activation sur le champ client
  new AutoComplete({
    inputElement: clientInput,
    suggestionContainer: document.querySelector("#suggestion-client"),
    loaderElement: document.querySelector("#loader-client"),
    debounceDelay: 300,
    fetchDataCallback: fetchClients,
    displayItemCallback: displayClients,
    onSelectCallback: onSelectClients,
    itemToStringCallback: (item) => `${item.num_client} - ${item.nom_client}`,
  });

  /**==================================================
   * sweetalert pour le bouton cloturer dit
   *==================================================*/

  configCloturDit.clotureDit.forEach((el) => {
    el.addEventListener("click", (e) => {
      e.preventDefault();
      let id = el.getAttribute("data-id");

      Swal.fire(configCloturDit.text).then((result) => {
        if (result.isConfirmed) {
          // Afficher un overlay de chargement
          affichageOverlay();

          // Ajouter un spinner CSS
          affichageSpinner();

          // Redirection après confirmation
          window.location.href = `${baseUrl}/atelier/demande-intervention/cloturer-annuler/${id}`;
        }
      });
    });
  });
});
