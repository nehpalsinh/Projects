document.getElementById("pizza-btn").addEventListener("click",
function()
{
   var mypizza= document.getElementById("pizza");
   if (mypizza.style.display=="none")
   {
    mypizza.style.display="block";
   }
   else
   {
    mypizza.style.display="none"
   }
}
)


// this new 

const form = document.querySelector("form");

form.addEventListener("submit", async (e) => {

    e.preventDefault();

    const data = {
        name: document.querySelector("#name").value,
        email: document.querySelector("#email").value,
        people: document.querySelector("#people").value,
        date: document.querySelector("#date").value
    };

    const response = await fetch("http://localhost:3000/api/reservation", {

        method: "POST",

        headers: {
            "Content-Type": "application/json"
        },

        body: JSON.stringify(data)

    });

    const result = await response.json();

    alert(result.message);

});