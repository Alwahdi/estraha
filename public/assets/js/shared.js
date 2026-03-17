 function extractNumbers(text) {
    let matches = text.match(/\d+/g);
    return matches ? matches.map(Number) : [];
  }//end fun_extract
  
  
  
export function sortEpesoides(array,play=false){
    array.sort(function (a, b) {
      let numbersA = extractNumbers($(a).text());
      let numbersB = extractNumbers($(b).text());
    
      for (let i = 0; i < Math.min(numbersA.length, numbersB.length); i++) {
        if (numbersA[i] !== numbersB[i]) {
          return numbersA[i] - numbersB[i];
        }
      }
      return numbersA.length - numbersB.length;
    });

    
  

  return array;
  }

  
 function showAlert(message, duration) {
    const alertBox = document.getElementById('customAlert');
    const alertMessage = document.getElementById('alertMessage');
    const closeAlertBtn = document.getElementById('closeAlertBtn');

    // تعيين الرسالة
    alertMessage.textContent = message;

    // إظهار الـ alert
    alertBox.style.display = 'block';

    // إغلاق الـ alert تلقائيًا بعد المدة المحددة
    setTimeout(() => {
        alertBox.style.display = 'none';
    }, duration);

    // إغلاق الـ alert يدويًا عند النقر على الزر
    closeAlertBtn.onclick = () => {
        alertBox.style.display = 'none';
    };
}

  

   function sortData(array,sortid){

    
    if (sortid){
      $(array).each(function(index, element) {
        $(element).attr('data-id', index + 1); // Assuming data-id starts from 1
       console.log(element);
    });

    }

    else{
      $(array).each(function(index, element) {
        $(element).text(index + 1); // Assuming data-id starts from 1
      
    });
    }
      
    
  }