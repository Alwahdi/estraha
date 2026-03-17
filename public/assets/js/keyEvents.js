$(document).ready(function() {
  // Initialize cards with tabindex and focus the first one
  $(".card").attr("tabindex", 0).first().addClass("focused").focus();
  
  // Single event handler for all keyboard navigation
  $(document).on("keydown", function(e) {
    const current = $(".focused");
    if (!current.length) {
      return;
    }
    const currentOffset = current.offset();
    if (!currentOffset) {
      return;
    }
    let nextElement = null;
    let shouldNavigate = false;
    let loc = "";

 // التركيز على حقل البحث عند الضغط على 's' أو '1' (فقط إذا لم يكن المستخدم يكتب في الحقل)
 if (e.key === "1" || e.key.toLowerCase() === 's') {
  const searchInput = $('#searchInput');
  const activeElement = document.activeElement;
  // لا تفعل شيئاً إذا كان المستخدم يكتب في input أو textarea
  if (activeElement && (activeElement.tagName === 'INPUT' || activeElement.tagName === 'TEXTAREA')) {
    return;
  }
  searchInput.focus();
  // لا تمسح النص - فقط ركز على الحقل
  return;
}
    // Handle Enter key for navigation
    if (e.key === "Enter") {
      e.preventDefault();
      const $focused = $(".focused");
      loc = $focused.attr("href");
      
      if (loc) {
        if ($focused.hasClass("folder-card")) {
          window.location.href = loc;
        } else {
          window.location.href = loc;
        }
      }
      return;
    }

    // Handle arrow key navigation
    switch(e.key) {
      case "Tab":
      case "ArrowLeft":
        e.preventDefault();
        nextElement = current.next(".card");
        break;
        
      case "ArrowRight":
        e.preventDefault();
        nextElement = current.prev(".card");
        break;
        
      case "ArrowDown":
        e.preventDefault();
        $(".card").each(function() {
          const element = $(this);
          const elementOffset = element.offset();
          
          if (Math.abs(elementOffset.left - currentOffset.left) < 5 && 
              elementOffset.top > currentOffset.top) {
            nextElement = element;
            return false;
          }
        });
        break;
        
      case "ArrowUp":
        e.preventDefault();
        let closestAbove = null;
        let minDistance = Infinity;
        
        $(".card").each(function() {
          const element = $(this);
          const elementOffset = element.offset();
          const distance = currentOffset.top - elementOffset.top;
          
          if (Math.abs(elementOffset.left - currentOffset.left) < 5 && 
              elementOffset.top < currentOffset.top && 
              distance < minDistance) {
            closestAbove = element;
            minDistance = distance;
          }
        });
        nextElement = closestAbove;
        break;
    }

    // Update focus if we found a new element to focus
    if (nextElement && nextElement.length) {
      current.removeClass("focused");
      nextElement.addClass("focused").focus();
      
      // Optional: Scroll into view if needed
      const container = nextElement.closest(".container");
      if (container.length) {
        const elemTop = nextElement.offset().top;
        const containerTop = container.offset().top;
        const containerBottom = containerTop + container.height();
        
        if (elemTop < containerTop || elemTop + nextElement.height() > containerBottom) {
          nextElement[0].scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
      }
    }
  });
});