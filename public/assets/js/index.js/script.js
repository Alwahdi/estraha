import { sortEpesoides } from "../shared.js";

$(document).ready(function () {

let episodes = $("#ebsection .card").toArray();
episodes=sortEpesoides(episodes);
$("#ebsection").html(episodes);

});

